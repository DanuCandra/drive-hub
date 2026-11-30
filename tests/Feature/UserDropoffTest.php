<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UserDropoffTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-11-30 06:00:00 Asia/Jakarta');
    }

    /** @return array<string, mixed> */
    private function gps(): array
    {
        return ['latitude' => 0, 'longitude' => 0, 'accuracy_meters' => 5, 'captured_at' => now('UTC')->format('Y-m-d\TH:i:s.v\Z'), 'idempotency_key' => (string) Str::uuid()];
    }

    /** @return array{Driver, Passenger, Passenger, string, string} */
    private function returning(string $origin = 'AST', bool $sameUser = false): array
    {
        $driver = Driver::factory()->create();
        $morning = Passenger::factory()->create();
        $passenger = $sameUser ? $morning : ($origin === 'MESS' ? Passenger::factory()->mess()->create() : Passenger::factory()->create());
        Location::factory()->create(['latitude' => 0, 'longitude' => 0]);
        $this->actingAs($driver->user);
        $session = $this->postJson('/api/v1/portal/clock-in', $this->gps())->assertCreated()->json('data.work_session_id');
        $departure = $this->postJson('/api/v1/portal/departure/drive-in', $this->gps() + ['work_session_id' => $session, 'passenger_id' => $morning->id, 'vehicle_id' => $driver->default_vehicle_id, 'origin_type' => 'AST'])->assertCreated()->json('data.id');
        $this->flushSession();
        $this->actingAs($morning->user);
        $this->postJson('/api/v1/portal/services/'.$departure.'/board', $this->gps())->assertCreated();
        $this->flushSession();
        $this->actingAs($driver->user);
        $this->travel(10)->hours();
        $service = $this->postJson('/api/v1/portal/return/drive-in', $this->gps() + ['work_session_id' => $session, 'passenger_id' => $passenger->id, 'vehicle_id' => $driver->default_vehicle_id, 'origin_type' => $passenger->default_origin_type, 'mess_location_id' => $passenger->mess_location_id])->assertCreated()->json('data.id');
        $this->flushSession();
        $this->actingAs($passenger->user);

        return [$driver, $morning, $passenger, $session, $service];
    }

    /** @return array<string, array{string}> */
    public static function origins(): array
    {
        return ['AST' => ['AST'], 'MESS' => ['MESS']];
    }

    #[DataProvider('origins')]
    public function test_selected_return_user_records_dropoff_without_closing_attendance_even_for_mess(string $origin): void
    {
        [$driver, , $passenger, $session, $service] = $this->returning($origin);
        $before = DB::table('work_sessions')->find($session);
        $attendance = DB::table('attendance_events')->get()->toArray();
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.services.0.can_confirm_dropoff', true)->assertJsonPath('data.services.0.can_confirm_boarding', false);
        $this->travel(30)->minutes();
        $payload = array_replace($this->gps(), ['latitude' => -6.95, 'longitude' => 110.43]);
        $response = $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', $payload)->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.service_id', $service)
            ->assertJsonPath('data.dropped_off_at', now('UTC')->toISOString())->assertJsonPath('data.confirmed_at', now('UTC')->toISOString())
            ->assertJsonPath('data.replayed', false)->assertJsonMissingPath('data.latitude');
        $event = DB::table('service_events')->where('event_type', 'user_dropped_off')->first();
        $this->assertSame($passenger->user_id, (int) $event->recorded_by_user_id);
        $this->assertEquals(-6.95, $event->latitude);
        $this->assertEquals(110.43, $event->longitude);
        $this->assertFalse((bool) $event->recorded_offline);
        $after = DB::table('work_sessions')->find($session);
        $this->assertSame('open', $after->status);
        $this->assertSame($before->recognized_start_at, $after->recognized_start_at);
        $this->assertNull($after->recognized_end_at);
        $this->assertNull($after->calculated_end_at);
        $this->assertNull($after->recognized_duration_minutes);
        $this->assertSame(5, (int) $after->lock_version);
        $this->assertEquals($attendance, DB::table('attendance_events')->get()->toArray());
        $this->assertDatabaseCount('service_events', 4);
        $this->assertDatabaseCount('audit_logs', 5);
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.services.0.dropped_off_at', $response->json('data.dropped_off_at'))->assertJsonPath('data.services.0.can_confirm_dropoff', false)->assertJsonMissingPath('data.services.0.latitude');
        $this->flushSession();
        $this->actingAs($driver->user);
        $projection = $this->getJson('/api/v1/portal/overview')->assertOk();
        $return = collect($projection->json('data.services'))->firstWhere('phase', 'return');
        $this->assertSame($response->json('data.dropped_off_at'), $return['dropped_off_at']);
        $this->assertNull($projection->json('data.attendance.clock_out_at'));
    }

    public function test_only_active_user_accounts_can_confirm_dropoff(): void
    {
        $this->postJson('/api/v1/portal/services/1/drop-off', $this->gps())->assertUnauthorized();
        foreach (['driver', 'ga', 'it'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->postJson('/api/v1/portal/services/1/drop-off', $this->gps())->assertForbidden();
        }
        $this->flushSession();
        $this->actingAs(User::factory()->passenger()->create(['is_active' => false]));
        $this->postJson('/api/v1/portal/services/1/drop-off', $this->gps())->assertUnauthorized();
    }

    public function test_morning_user_cannot_confirm_another_return_user_and_phases_cannot_be_mixed(): void
    {
        [, $morning, $passenger, , $service] = $this->returning();
        $this->flushSession();
        $this->actingAs($morning->user);
        $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', $this->gps())->assertNotFound();
        $departure = DB::table('work_session_services')->where('phase', 'departure')->value('id');
        $this->postJson('/api/v1/portal/services/'.$departure.'/drop-off', $this->gps())->assertNotFound();
        $this->flushSession();
        $this->actingAs($passenger->user);
        $this->postJson('/api/v1/portal/services/'.$service.'/board', $this->gps())->assertNotFound();
        $this->assertSame(0, DB::table('service_events')->where('event_type', 'user_dropped_off')->count());
    }

    public function test_return_drive_in_is_required_and_future_drive_in_cannot_be_confirmed(): void
    {
        [, , , , $service] = $this->returning();
        DB::table('service_events')->where('work_session_service_id', $service)->update(['recorded_at' => now('UTC')->addHour()->format('Y-m-d H:i:s.u')]);
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.services.0.can_confirm_dropoff', false);
        $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', $this->gps())->assertConflict();
        DB::table('service_events')->where('work_session_service_id', $service)->delete();
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.services.0.can_confirm_dropoff', false);
        $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', $this->gps())->assertConflict();
    }

    public function test_closed_cancelled_or_clocked_out_sessions_do_not_accept_new_dropoff(): void
    {
        [, , , $session, $service] = $this->returning();
        foreach (['completed', 'cancelled'] as $status) {
            DB::table('work_sessions')->where('id', $session)->update(['status' => $status]);
            $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', $this->gps())->assertConflict();
        }
        DB::table('work_sessions')->where('id', $session)->update(['status' => 'open']);
        $clockOut = (array) DB::table('attendance_events')->where('work_session_id', $session)->first();
        unset($clockOut['id']);
        $clockOut['event_type'] = 'clock_out';
        $clockOut['idempotency_key'] = (string) Str::uuid();
        DB::table('attendance_events')->insert($clockOut);
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.services.0.can_confirm_dropoff', false);
        $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', $this->gps())->assertConflict();
    }

    public function test_exact_retry_preserves_dropoff_after_gps_expires_and_session_closes(): void
    {
        [, , , $session, $service] = $this->returning();
        $input = $this->gps();
        $first = $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', $input)->assertCreated();
        $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', $this->gps())->assertConflict();
        $this->travel(5)->minutes();
        DB::table('work_sessions')->where('id', $session)->update(['status' => 'completed']);
        $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', $input)->assertOk()->assertJsonPath('data.replayed', true)->assertJsonPath('data.id', $first->json('data.id'))->assertJsonPath('data.dropped_off_at', $first->json('data.dropped_off_at'));
        $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', array_replace($input, ['accuracy_meters' => 15]))->assertConflict();
        $this->assertDatabaseCount('service_events', 4);
        $this->assertDatabaseCount('audit_logs', 5);
    }

    public function test_stale_gps_injected_times_and_cross_event_keys_are_rejected_without_writes(): void
    {
        [, , , , $service] = $this->returning();
        foreach ([-61, 11] as $seconds) {
            $input = array_replace($this->gps(), ['captured_at' => now('UTC')->addSeconds($seconds)->format('Y-m-d\TH:i:s.v\Z')]);
            $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', $input)->assertUnprocessable()->assertJsonValidationErrors('captured_at');
        }
        $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', $this->gps() + ['recorded_at' => '2000-01-01', 'event_type' => 'clock_out', 'recognized_end_at' => '2000-01-01'])->assertUnprocessable()->assertJsonValidationErrors(['recorded_at', 'event_type', 'recognized_end_at']);
        $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', array_replace($this->gps(), ['idempotency_key' => DB::table('service_events')->where('event_type', 'drive_in')->value('idempotency_key')]))->assertConflict();
        $this->assertDatabaseCount('service_events', 3);
    }

    public function test_dropoff_releases_pending_user_but_keeps_vehicle_held_until_driver_clock_out(): void
    {
        [$driver, , , , $service] = $this->returning('AST', true);
        $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', $this->gps())->assertCreated();
        $this->flushSession();
        $this->actingAs(Driver::factory()->create()->user);
        $response = $this->getJson('/api/v1/portal/departure/options')->assertOk();
        $car = collect($response->json('data.vehicles'))->firstWhere('id', (string) $driver->default_vehicle_id);
        $this->assertFalse($car['available']);
    }

    public function test_an_open_overnight_return_uses_current_confirmation_time_not_the_service_date(): void
    {
        [, , , $session, $service] = $this->returning();
        $this->travel(1)->days();
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.services.0.can_confirm_dropoff', true);
        $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', $this->gps())->assertCreated()->assertJsonPath('data.dropped_off_at', now('UTC')->toISOString());
        $this->assertSame('2026-11-30', DB::table('work_sessions')->find($session)->service_date);
    }

    public function test_audit_failure_rolls_back_dropoff_and_session_version(): void
    {
        [, , , $session, $service] = $this->returning();
        AuditLog::creating(function (): void {
            throw new \RuntimeException('Audit unavailable');
        });
        try {
            $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', $this->gps())->assertServerError();
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertDatabaseCount('service_events', 3);
        $this->assertSame(4, (int) DB::table('work_sessions')->find($session)->lock_version);
    }
}
