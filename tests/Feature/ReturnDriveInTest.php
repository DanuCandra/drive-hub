<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\ServiceStandard;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReturnDriveInTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-11-28 06:00:00 Asia/Jakarta');
    }

    /** @return array<string, mixed> */
    private function gps(): array
    {
        return ['latitude' => 0, 'longitude' => 0, 'accuracy_meters' => 5, 'captured_at' => now('UTC')->format('Y-m-d\TH:i:s.v\Z'), 'idempotency_key' => (string) Str::uuid()];
    }

    /** @return array{Driver, Passenger, string, string} */
    private function departure(bool $boarded = true): array
    {
        $driver = Driver::factory()->create();
        $passenger = Passenger::factory()->create(['default_driver_id' => $driver->id]);
        Location::factory()->create(['latitude' => 0, 'longitude' => 0]);
        $this->actingAs($driver->user);
        $session = $this->postJson('/api/v1/portal/clock-in', $this->gps())->assertCreated()->json('data.work_session_id');
        $service = $this->postJson('/api/v1/portal/departure/drive-in', $this->input($session, $passenger, $driver->defaultVehicle))->assertCreated()->json('data.id');
        if ($boarded) {
            $this->flushSession();
            $this->actingAs($passenger->user);
            $this->postJson('/api/v1/portal/services/'.$service.'/board', $this->gps())->assertCreated();
            $this->flushSession();
            $this->actingAs($driver->user);
        }

        return [$driver, $passenger, $session, $service];
    }

    /** @return array<string, mixed> */
    private function input(string $session, Passenger $passenger, Vehicle $vehicle): array
    {
        return $this->gps() + ['work_session_id' => $session, 'passenger_id' => $passenger->id, 'vehicle_id' => $vehicle->id, 'origin_type' => $passenger->default_origin_type, 'mess_location_id' => $passenger->mess_location_id];
    }

    public function test_return_requires_active_driver_and_is_not_an_admin_or_user_action(): void
    {
        $this->postJson('/api/v1/portal/return/drive-in', [])->assertUnauthorized();
        foreach (['user', 'it', 'ga'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->postJson('/api/v1/portal/return/drive-in', [])->assertForbidden();
            $this->getJson('/api/v1/portal/return/options?work_session_id=1')->assertForbidden();
        }
        $this->flushSession();
        $this->actingAs(User::factory()->driver()->create(['is_active' => false]));
        $this->getJson('/api/v1/portal/return/options?work_session_id=1')->assertUnauthorized();
    }

    public function test_return_stays_locked_until_departure_user_actually_confirms_boarding(): void
    {
        [$driver, $passenger, $session, $service] = $this->departure(false);
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.attendance.can_start_return', false);
        $this->getJson('/api/v1/portal/return/options?work_session_id='.$session)->assertConflict();
        $this->postJson('/api/v1/portal/return/drive-in', $this->input($session, $passenger, $driver->defaultVehicle))->assertConflict();
        DB::table('work_sessions')->where('id', $session)->update(['recognized_start_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
        $this->postJson('/api/v1/portal/return/drive-in', $this->input($session, $passenger, $driver->defaultVehicle))->assertConflict();
        $this->assertDatabaseCount('work_session_services', 1);
        $this->assertSame('departure', DB::table('work_session_services')->find($service)->phase);
    }

    public function test_same_vehicle_can_be_reused_and_defaults_follow_current_vehicle_and_master_user(): void
    {
        [$driver, $passenger, $session] = $this->departure();
        $actualVehicle = $driver->defaultVehicle;
        $driver->update(['default_vehicle_id' => Vehicle::factory()->create()->id]);
        $response = $this->getJson('/api/v1/portal/return/options?work_session_id='.$session)->assertOk()->assertJsonPath('data.default_vehicle_id', (string) $actualVehicle->id);
        $available = collect($response->json('data.vehicles'))->firstWhere('id', (string) $actualVehicle->id);
        $this->assertTrue($available['available']);
        $this->assertTrue(collect($response->json('data.passengers'))->firstWhere('id', (string) $passenger->id)['is_default']);
        $this->postJson('/api/v1/portal/return/drive-in', $this->input($session, $passenger, $actualVehicle))->assertCreated()->assertJsonPath('data.phase', 'return');
    }

    public function test_return_allows_a_different_user_and_vehicle_and_preserves_all_attendance_evidence(): void
    {
        [$driver, $morning, $session, $departure] = $this->departure();
        $before = DB::table('work_sessions')->find($session);
        $beforeEvents = DB::table('attendance_events')->get()->toArray();
        $beforeDeparture = DB::table('work_session_services')->find($departure);
        $passenger = Passenger::factory()->create();
        ServiceStandard::factory()->for($passenger)->create(['return_minutes' => 35]);
        $vehicle = Vehicle::factory()->create();
        $this->travel(10)->minutes();
        $input = array_replace($this->input($session, $passenger, $vehicle), ['latitude' => -6.95, 'longitude' => 110.43]);
        $result = $this->postJson('/api/v1/portal/return/drive-in', $input)->assertCreated();
        $return = DB::table('work_session_services')->where('phase', 'return')->first();
        $snapshot = json_decode($return->selection_snapshot, true);
        $this->assertSame($passenger->id, (int) $return->passenger_id);
        $this->assertSame($vehicle->id, (int) $return->vehicle_id);
        $this->assertNull($return->expected_pickup_at);
        $this->assertSame(35, $snapshot['return_minutes']);
        $this->assertNull($snapshot['expected_departure_at']);
        $this->assertSame($before->recognized_start_at, DB::table('work_sessions')->find($session)->recognized_start_at);
        $this->assertNull(DB::table('work_sessions')->find($session)->recognized_end_at);
        $this->assertEquals($beforeEvents, DB::table('attendance_events')->get()->toArray());
        $this->assertEquals($beforeDeparture, DB::table('work_session_services')->find($departure));
        $this->assertDatabaseCount('service_events', 3);
        $this->assertSame(0, DB::table('service_events')->where('event_type', 'user_dropped_off')->count());
        $event = DB::table('service_events')->where('work_session_service_id', $return->id)->first();
        $this->assertEquals(-6.95, $event->latitude);
        $this->assertFalse((bool) $event->recorded_offline);
        $this->flushSession();
        $this->actingAs($passenger->user);
        $this->getJson('/api/v1/portal/overview')->assertOk()->assertJsonCount(1, 'data.services')->assertJsonPath('data.services.0.phase', 'return')->assertJsonPath('data.services.0.drive_in_at', $result->json('data.recorded_at'));
        $this->flushSession();
        $this->actingAs($morning->user);
        $this->getJson('/api/v1/portal/overview')->assertJsonCount(1, 'data.services')->assertJsonPath('data.services.0.phase', 'departure');
    }

    public function test_mess_return_users_remain_scoped_to_the_exact_mess(): void
    {
        [$driver, , $session] = $this->departure();
        $passenger = Passenger::factory()->mess()->create();
        $other = Location::factory()->mess()->create();
        $input = $this->input($session, $passenger, $driver->defaultVehicle);
        $this->postJson('/api/v1/portal/return/drive-in', array_replace($input, ['mess_location_id' => $other->id]))->assertUnprocessable()->assertJsonValidationErrors('passenger_id');
        $this->postJson('/api/v1/portal/return/drive-in', $input)->assertCreated();
        $this->assertNull(json_decode(DB::table('work_session_services')->where('phase', 'return')->value('selection_snapshot'), true)['return_minutes']);
    }

    public function test_return_replay_is_exact_and_does_not_create_another_event(): void
    {
        [$driver, $passenger, $session] = $this->departure();
        $input = $this->input($session, $passenger, $driver->defaultVehicle);
        $first = $this->postJson('/api/v1/portal/return/drive-in', $input)->assertCreated();
        $this->travel(5)->minutes();
        DB::table('work_sessions')->where('id', $session)->update(['status' => 'completed']);
        $this->postJson('/api/v1/portal/return/drive-in', $input)->assertOk()->assertJsonPath('data.replayed', true)->assertJsonPath('data.recorded_at', $first->json('data.recorded_at'));
        $this->postJson('/api/v1/portal/return/drive-in', array_replace($input, ['latitude' => 1]))->assertConflict();
        $this->assertDatabaseCount('service_events', 3);
        $this->assertDatabaseCount('audit_logs', 4);
    }

    public function test_duplicate_new_requests_and_cross_phase_keys_are_rejected(): void
    {
        [$driver, $passenger, $session] = $this->departure();
        $input = $this->input($session, $passenger, $driver->defaultVehicle);
        $input['idempotency_key'] = DB::table('service_events')->where('event_type', 'drive_in')->value('idempotency_key');
        $this->postJson('/api/v1/portal/return/drive-in', $input)->assertConflict();
        $this->postJson('/api/v1/portal/return/drive-in', $this->input($session, $passenger, $driver->defaultVehicle))->assertCreated();
        $this->postJson('/api/v1/portal/return/drive-in', $this->input($session, $passenger, $driver->defaultVehicle))->assertConflict();
        $this->getJson('/api/v1/portal/return/options?work_session_id='.$session)->assertConflict();
    }

    public function test_pending_return_user_and_other_session_vehicle_cannot_be_claimed_twice(): void
    {
        [$first, $passenger, $firstSession] = $this->departure();
        $this->postJson('/api/v1/portal/return/drive-in', $this->input($firstSession, $passenger, $first->defaultVehicle))->assertCreated();
        $this->flushSession();
        [$second, $other, $secondSession] = $this->departure();
        $this->postJson('/api/v1/portal/return/drive-in', $this->input($secondSession, $other, $first->defaultVehicle))->assertUnprocessable()->assertJsonValidationErrors('vehicle_id');
        $this->postJson('/api/v1/portal/return/drive-in', $this->input($secondSession, $passenger, $second->defaultVehicle))->assertUnprocessable()->assertJsonValidationErrors('passenger_id');
    }

    public function test_wrong_owner_closed_session_stale_gps_and_forged_payload_are_rejected(): void
    {
        [$driver, $passenger, $session] = $this->departure();
        $input = $this->input($session, $passenger, $driver->defaultVehicle);
        $this->flushSession();
        $this->actingAs(Driver::factory()->create()->user);
        $this->getJson('/api/v1/portal/return/options?work_session_id='.$session)->assertNotFound();
        $this->postJson('/api/v1/portal/return/drive-in', $input)->assertNotFound();
        $this->flushSession();
        $this->actingAs($driver->user);
        DB::table('work_sessions')->where('id', $session)->update(['status' => 'completed']);
        $this->postJson('/api/v1/portal/return/drive-in', $input)->assertConflict();
        DB::table('work_sessions')->where('id', $session)->update(['status' => 'open']);
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/portal/return/drive-in', $input)->assertUnprocessable()->assertJsonValidationErrors('captured_at');
        $this->postJson('/api/v1/portal/return/drive-in', $input + ['phase' => 'departure', 'recognized_end_at' => '2000-01-01'])->assertUnprocessable()->assertJsonValidationErrors(['phase', 'recognized_end_at']);
    }

    public function test_pending_return_appears_before_the_same_users_confirmed_departure(): void
    {
        [$driver, $passenger, $session] = $this->departure();
        $this->postJson('/api/v1/portal/return/drive-in', $this->input($session, $passenger, $driver->defaultVehicle))->assertCreated();
        $this->flushSession();
        $this->actingAs($passenger->user);
        $this->getJson('/api/v1/portal/overview')->assertJsonCount(2, 'data.services')->assertJsonPath('data.services.0.phase', 'return')->assertJsonPath('data.services.1.phase', 'departure');
    }

    public function test_old_vehicle_is_released_only_after_return_drive_in_commits(): void
    {
        [$driver, $passenger, $session] = $this->departure();
        $oldVehicle = $driver->defaultVehicle;
        $newVehicle = Vehicle::factory()->create();
        $this->postJson('/api/v1/portal/return/drive-in', $this->input($session, $passenger, $newVehicle))->assertCreated();
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.attendance.can_start_return', false);
        $this->flushSession();
        $this->actingAs(Driver::factory()->create()->user);
        $response = $this->getJson('/api/v1/portal/departure/options')->assertOk();
        $vehicles = collect($response->json('data.vehicles'))->keyBy('id');
        $this->assertTrue($vehicles[(string) $oldVehicle->id]['available']);
        $this->assertFalse($vehicles[(string) $newVehicle->id]['available']);
    }

    public function test_future_boarding_or_missing_departure_drive_in_cannot_unlock_return(): void
    {
        [$driver, $passenger, $session] = $this->departure();
        DB::table('service_events')->where('event_type', 'user_boarded')->update(['recorded_at' => now('UTC')->addHour()->format('Y-m-d H:i:s.u')]);
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.attendance.can_start_return', false);
        $this->postJson('/api/v1/portal/return/drive-in', $this->input($session, $passenger, $driver->defaultVehicle))->assertConflict();
        DB::table('service_events')->where('event_type', 'user_boarded')->update(['recorded_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
        DB::table('service_events')->where('event_type', 'drive_in')->delete();
        $this->postJson('/api/v1/portal/return/drive-in', $this->input($session, $passenger, $driver->defaultVehicle))->assertConflict();
    }

    public function test_audit_failure_rolls_back_return_selection_event_and_version(): void
    {
        [$driver, $passenger, $session] = $this->departure();
        AuditLog::creating(function (): void {
            throw new \RuntimeException('Audit unavailable');
        });
        try {
            $this->postJson('/api/v1/portal/return/drive-in', $this->input($session, $passenger, $driver->defaultVehicle))->assertServerError();
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertDatabaseCount('work_session_services', 1);
        $this->assertDatabaseCount('service_events', 2);
        $this->assertSame(3, (int) DB::table('work_sessions')->find($session)->lock_version);
    }
}
