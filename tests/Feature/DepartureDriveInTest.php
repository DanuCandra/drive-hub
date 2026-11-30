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
use RuntimeException;
use Tests\TestCase;

class DepartureDriveInTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-11-28 05:30:00 Asia/Jakarta');
    }

    /** @return array<string, mixed> */
    private function gps(): array
    {
        return ['latitude' => 0, 'longitude' => 0, 'accuracy_meters' => 5, 'captured_at' => now('UTC')->format('Y-m-d\TH:i:s.v\Z'), 'idempotency_key' => (string) Str::uuid()];
    }

    private function enter(Driver $driver): string
    {
        $this->flushSession();
        $this->actingAs($driver->user);
        if (! Location::where('latitude', 0)->exists()) {
            Location::factory()->create(['latitude' => 0, 'longitude' => 0]);
        }

        return $this->postJson('/api/v1/portal/clock-in', $this->gps())->assertCreated()->json('data.work_session_id');
    }

    /** @return array<string, mixed> */
    private function input(string $session, Passenger $passenger, Vehicle $vehicle): array
    {
        return $this->gps() + ['work_session_id' => $session, 'passenger_id' => $passenger->id, 'vehicle_id' => $vehicle->id, 'origin_type' => $passenger->default_origin_type, 'mess_location_id' => $passenger->mess_location_id];
    }

    public function test_only_active_drivers_with_profiles_can_use_departure_endpoints(): void
    {
        $this->getJson('/api/v1/portal/departure/options')->assertUnauthorized();
        $this->postJson('/api/v1/portal/departure/drive-in', [])->assertUnauthorized();
        foreach (['it', 'ga', 'user'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->getJson('/api/v1/portal/departure/options')->assertForbidden();
            $this->postJson('/api/v1/portal/departure/drive-in', [])->assertForbidden();
        }
        $this->flushSession();
        $this->actingAs(User::factory()->driver()->create());
        $this->getJson('/api/v1/portal/departure/options')->assertUnprocessable();
        $this->flushSession();
        $this->actingAs(User::factory()->driver()->create(['is_active' => false]));
        $this->getJson('/api/v1/portal/departure/options')->assertUnauthorized();
        $this->assertDatabaseCount('work_session_services', 0);
    }

    public function test_options_use_real_defaults_without_exposing_private_data_or_inactive_accounts(): void
    {
        $driver = Driver::factory()->create();
        $default = Passenger::factory()->create(['default_driver_id' => $driver->id]);
        $mess = Passenger::factory()->mess()->create();
        Passenger::factory()->for(User::factory()->passenger()->create(['is_active' => false]))->create();
        ServiceStandard::factory()->for($default)->create(['outbound_minutes' => 25]);
        $this->actingAs($driver->user);
        $response = $this->getJson('/api/v1/portal/departure/options')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(2, 'data.passengers')->assertJsonPath('data.default_vehicle_id', (string) $driver->default_vehicle_id)
            ->assertJsonPath('data.passengers.0.id', (string) $default->id)->assertJsonPath('data.passengers.0.is_default', true)
            ->assertJsonPath('data.passengers.0.outbound_minutes', 25)->assertJsonPath('data.passengers.1.mess_location_id', (string) $mess->mess_location_id)
            ->assertJsonMissingPath('data.passengers.0.password')->assertJsonMissingPath('data.messes.0.latitude');
        $this->assertCount(1, $response->json('data.vehicles'));
        $this->assertDatabaseCount('work_sessions', 0);
    }

    public function test_departure_records_real_gps_selection_and_schedule_without_altering_attendance(): void
    {
        $driver = Driver::factory()->create();
        $session = $this->enter($driver);
        $original = DB::table('work_sessions')->find($session);
        $passenger = Passenger::factory()->create(['pickup_time' => '06:00:00.0000000']);
        ServiceStandard::factory()->for($passenger)->create(['outbound_minutes' => 30]);
        $otherVehicle = Vehicle::factory()->create();
        $this->travel(10)->minutes();
        $input = array_replace($this->input($session, $passenger, $otherVehicle), ['latitude' => 1.23, 'longitude' => 110.45]);
        $response = $this->postJson('/api/v1/portal/departure/drive-in', $input)->assertCreated()->assertJsonPath('data.replayed', false);
        $service = DB::table('work_session_services')->first();
        $event = DB::table('service_events')->first();
        $this->assertSame('departure', $service->phase);
        $this->assertSame($passenger->id, (int) $service->passenger_id);
        $this->assertSame($otherVehicle->id, (int) $service->vehicle_id);
        $this->assertEquals(1.23, $event->latitude);
        $this->assertEquals(110.45, $event->longitude);
        $this->assertSame('drive_in', $event->event_type);
        $this->assertFalse((bool) $event->recorded_offline);
        $this->assertSame($original->recognized_start_at, DB::table('work_sessions')->find($session)->recognized_start_at);
        $this->assertNull(DB::table('work_sessions')->find($session)->recognized_end_at);
        $this->assertDatabaseCount('attendance_events', 1);
        $this->assertDatabaseCount('service_events', 1);
        $this->assertDatabaseCount('audit_logs', 2);
        $this->getJson('/api/v1/portal/overview')->assertOk()->assertJsonCount(1, 'data.services')
            ->assertJsonPath('data.services.0.drive_in_at', $response->json('data.recorded_at'))
            ->assertJsonPath('data.services.0.planned_departure_at', '2026-11-27T22:30:00.000000Z')
            ->assertJsonPath('data.services.0.boarded_at', null);
        $this->flushSession();
        $this->actingAs($passenger->user);
        $this->getJson('/api/v1/portal/overview')->assertOk()->assertJsonPath('data.services.0.plate_number', $otherVehicle->plate_number)
            ->assertJsonMissingPath('data.services.0.latitude')->assertJsonPath('data.attendance', null);
    }

    public function test_origin_can_differ_from_clock_in_but_mess_users_must_match_the_selected_mess(): void
    {
        $driver = Driver::factory()->create();
        $session = $this->enter($driver);
        $passenger = Passenger::factory()->mess()->create(['pickup_time' => '06:15:00']);
        $otherMess = Location::factory()->mess()->create();
        $input = $this->input($session, $passenger, $driver->defaultVehicle);
        $this->postJson('/api/v1/portal/departure/drive-in', array_replace($input, ['origin_type' => 'AST', 'mess_location_id' => null]))->assertUnprocessable()->assertJsonValidationErrors('passenger_id');
        $this->postJson('/api/v1/portal/departure/drive-in', array_replace($input, ['mess_location_id' => $otherMess->id]))->assertUnprocessable()->assertJsonValidationErrors('passenger_id');
        $this->postJson('/api/v1/portal/departure/drive-in', $input)->assertCreated();
        $this->getJson('/api/v1/portal/overview')->assertOk()->assertJsonPath('data.services.0.origin_type', 'MESS')
            ->assertJsonPath('data.services.0.planned_departure_at', '2026-11-27T23:15:00.000000Z');
    }

    public function test_missing_outbound_standard_remains_unknown_instead_of_zero(): void
    {
        $driver = Driver::factory()->create();
        $session = $this->enter($driver);
        $passenger = Passenger::factory()->create();
        $this->postJson('/api/v1/portal/departure/drive-in', $this->input($session, $passenger, $driver->defaultVehicle))->assertCreated();
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.services.0.planned_departure_at', null);
    }

    public function test_replay_is_immutable_and_survives_stale_gps_or_changed_master_data(): void
    {
        $driver = Driver::factory()->create();
        $session = $this->enter($driver);
        $passenger = Passenger::factory()->create();
        $input = $this->input($session, $passenger, $driver->defaultVehicle);
        $first = $this->postJson('/api/v1/portal/departure/drive-in', $input)->assertCreated();
        $passenger->user->update(['name' => 'Changed']);
        $driver->defaultVehicle->update(['plate_number' => 'NEW PLATE']);
        $this->travel(10)->minutes();
        $this->postJson('/api/v1/portal/departure/drive-in', $input)->assertOk()->assertJsonPath('data.replayed', true)
            ->assertJsonPath('data.user_name', $first->json('data.user_name'))->assertJsonPath('data.plate_number', $first->json('data.plate_number'));
        $this->postJson('/api/v1/portal/departure/drive-in', array_replace($input, ['latitude' => 2]))->assertConflict();
        $this->postJson('/api/v1/portal/departure/drive-in', $this->input($session, $passenger, $driver->defaultVehicle))->assertConflict();
        $this->assertDatabaseCount('service_events', 1);
        $this->assertDatabaseCount('work_session_services', 1);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_driver_cannot_use_another_session_a_closed_session_or_a_session_without_clock_in(): void
    {
        $owner = Driver::factory()->create();
        $session = $this->enter($owner);
        $passenger = Passenger::factory()->create();
        $input = $this->input($session, $passenger, $owner->defaultVehicle);
        $this->flushSession();
        $this->actingAs(Driver::factory()->create()->user);
        $this->postJson('/api/v1/portal/departure/drive-in', $input)->assertNotFound();
        $this->flushSession();
        $this->actingAs($owner->user);
        DB::table('work_sessions')->where('id', $session)->update(['status' => 'completed']);
        $this->postJson('/api/v1/portal/departure/drive-in', $input)->assertConflict();
        DB::table('work_sessions')->where('id', $session)->update(['status' => 'open']);
        DB::table('attendance_events')->delete();
        $this->postJson('/api/v1/portal/departure/drive-in', $input)->assertConflict();
        $this->assertDatabaseCount('service_events', 0);
    }

    public function test_vehicle_and_pending_user_cannot_be_claimed_by_two_drivers(): void
    {
        $first = Driver::factory()->create();
        $session = $this->enter($first);
        $passenger = Passenger::factory()->create();
        $this->postJson('/api/v1/portal/departure/drive-in', $this->input($session, $passenger, $first->defaultVehicle))->assertCreated();
        $second = Driver::factory()->create();
        $secondSession = $this->enter($second);
        $otherUser = Passenger::factory()->create();
        $this->getJson('/api/v1/portal/departure/options')->assertJsonPath('data.passengers.0.available', false);
        $this->postJson('/api/v1/portal/departure/drive-in', $this->input($secondSession, $otherUser, $first->defaultVehicle))->assertUnprocessable()->assertJsonValidationErrors('vehicle_id');
        $this->postJson('/api/v1/portal/departure/drive-in', $this->input($secondSession, $passenger, $second->defaultVehicle))->assertUnprocessable()->assertJsonValidationErrors('passenger_id');
        $this->postJson('/api/v1/portal/departure/drive-in', $this->input($secondSession, $otherUser, $second->defaultVehicle))->assertCreated();
        $this->assertDatabaseCount('service_events', 2);
    }

    public function test_inactive_or_changed_role_user_stale_gps_and_injected_fields_are_rejected(): void
    {
        $driver = Driver::factory()->create();
        $session = $this->enter($driver);
        $passenger = Passenger::factory()->create();
        $input = $this->input($session, $passenger, $driver->defaultVehicle);
        $passenger->user->forceFill(['is_active' => false])->save();
        $this->postJson('/api/v1/portal/departure/drive-in', $input)->assertUnprocessable()->assertJsonValidationErrors('passenger_id');
        $passenger->user->forceFill(['is_active' => true, 'role' => 'ga'])->save();
        $this->postJson('/api/v1/portal/departure/drive-in', $input)->assertUnprocessable()->assertJsonValidationErrors('passenger_id');
        $passenger->user->forceFill(['role' => 'user'])->save();
        $this->travel(61)->seconds();
        $this->postJson('/api/v1/portal/departure/drive-in', $input)->assertUnprocessable()->assertJsonValidationErrors('captured_at');
        $this->postJson('/api/v1/portal/departure/drive-in', $input + ['phase' => 'return', 'recorded_at' => '2020-01-01', 'driver_id' => $driver->id])->assertUnprocessable()->assertJsonValidationErrors(['phase', 'recorded_at', 'driver_id']);
        $this->assertDatabaseCount('work_session_services', 0);
    }

    public function test_audit_failure_rolls_back_selection_event_and_session_version(): void
    {
        $driver = Driver::factory()->create();
        $session = $this->enter($driver);
        $passenger = Passenger::factory()->create();
        AuditLog::creating(function (): void {
            throw new RuntimeException('Audit unavailable');
        });
        try {
            $this->postJson('/api/v1/portal/departure/drive-in', $this->input($session, $passenger, $driver->defaultVehicle))->assertServerError();
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertDatabaseCount('work_session_services', 0);
        $this->assertDatabaseCount('service_events', 0);
        $this->assertSame(1, (int) DB::table('work_sessions')->find($session)->lock_version);
    }
}
