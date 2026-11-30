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
use RuntimeException;
use Tests\TestCase;

class UserBoardingTest extends TestCase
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

    /** @return array{Driver, Passenger, string, string} */
    private function departure(string $origin = 'AST'): array
    {
        $driver = Driver::factory()->create();
        $passenger = $origin === 'MESS' ? Passenger::factory()->mess()->create() : Passenger::factory()->create();
        Location::factory()->create(['latitude' => 0, 'longitude' => 0]);
        $this->actingAs($driver->user);
        $session = $this->postJson('/api/v1/portal/clock-in', $this->gps())->assertCreated()->json('data.work_session_id');
        $service = $this->postJson('/api/v1/portal/departure/drive-in', $this->gps() + ['work_session_id' => $session, 'passenger_id' => $passenger->id, 'vehicle_id' => $driver->default_vehicle_id, 'origin_type' => $origin, 'mess_location_id' => $passenger->mess_location_id])->assertCreated()->json('data.id');
        $this->flushSession();
        $this->actingAs($passenger->user);

        return [$driver, $passenger, $session, $service];
    }

    public function test_only_active_user_accounts_can_confirm_boarding(): void
    {
        $this->postJson('/api/v1/portal/services/1/board', $this->gps())->assertUnauthorized();
        foreach (['it', 'ga', 'driver'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->postJson('/api/v1/portal/services/1/board', $this->gps())->assertForbidden();
        }
        $this->flushSession();
        $this->actingAs(User::factory()->passenger()->create(['is_active' => false]));
        $this->postJson('/api/v1/portal/services/1/board', $this->gps())->assertUnauthorized();
        $this->assertDatabaseCount('service_events', 0);
    }

    /** @return array<string, array{string}> */
    public static function origins(): array
    {
        return ['AST' => ['AST'], 'MESS' => ['MESS']];
    }

    #[DataProvider('origins')]
    public function test_selected_user_confirms_once_with_time_and_gps_without_changing_attendance(string $origin): void
    {
        [$driver, $passenger, $session, $service] = $this->departure($origin);
        $before = DB::table('work_sessions')->find($session);
        $driveIn = DB::table('service_events')->where('event_type', 'drive_in')->first();
        $this->getJson('/api/v1/portal/overview')->assertOk()->assertJsonPath('data.services.0.can_confirm_boarding', true);
        $this->travel(30)->minutes();
        $input = array_replace($this->gps(), ['latitude' => -6.95, 'longitude' => 110.43]);
        $response = $this->postJson('/api/v1/portal/services/'.$service.'/board', $input)->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.service_id', $service)->assertJsonPath('data.replayed', false)
            ->assertJsonPath('data.boarded_at', now('UTC')->toISOString())->assertJsonMissingPath('data.latitude');
        $event = DB::table('service_events')->where('event_type', 'user_boarded')->first();
        $this->assertSame($passenger->user_id, (int) $event->recorded_by_user_id);
        $this->assertEquals(-6.95, $event->latitude);
        $this->assertEquals(110.43, $event->longitude);
        $this->assertEquals(5, $event->accuracy_meters);
        $this->assertFalse((bool) $event->recorded_offline);
        $this->assertSame($driveIn->recorded_at, DB::table('service_events')->find($driveIn->id)->recorded_at);
        $after = DB::table('work_sessions')->find($session);
        $this->assertSame($before->recognized_start_at, $after->recognized_start_at);
        $this->assertSame($before->calculated_start_at, $after->calculated_start_at);
        $this->assertNull($after->recognized_end_at);
        $this->assertNull($after->recognized_duration_minutes);
        $this->assertSame(3, (int) $after->lock_version);
        $this->assertDatabaseCount('attendance_events', 1);
        $this->assertDatabaseCount('service_events', 2);
        $this->assertDatabaseCount('audit_logs', 3);
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.services.0.boarded_at', $response->json('data.boarded_at'))
            ->assertJsonPath('data.services.0.can_confirm_boarding', false)->assertJsonPath('data.attendance', null)->assertJsonMissingPath('data.services.0.latitude');
        $this->flushSession();
        $this->actingAs($driver->user);
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.services.0.boarded_at', $response->json('data.boarded_at'))
            ->assertJsonPath('data.services.0.can_confirm_boarding', false);
    }

    public function test_other_user_and_user_without_profile_cannot_read_or_confirm_the_service(): void
    {
        [, , , $service] = $this->departure();
        $this->flushSession();
        $this->actingAs(Passenger::factory()->create()->user);
        $this->getJson('/api/v1/portal/overview')->assertJsonCount(0, 'data.services');
        $this->postJson('/api/v1/portal/services/'.$service.'/board', $this->gps())->assertNotFound();
        $this->flushSession();
        $this->actingAs(User::factory()->passenger()->create());
        $this->postJson('/api/v1/portal/services/'.$service.'/board', $this->gps())->assertNotFound();
        $this->assertDatabaseCount('service_events', 1);
    }

    public function test_confirmation_requires_drive_in_and_cannot_target_a_return_phase(): void
    {
        [, , , $service] = $this->departure();
        DB::table('service_events')->where('work_session_service_id', $service)->delete();
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.services.0.can_confirm_boarding', false);
        $this->postJson('/api/v1/portal/services/'.$service.'/board', $this->gps())->assertConflict();
        DB::table('work_session_services')->where('id', $service)->update(['phase' => 'return']);
        $this->postJson('/api/v1/portal/services/'.$service.'/board', $this->gps())->assertNotFound();
        $this->assertDatabaseCount('service_events', 0);
    }

    public function test_closed_cancelled_or_missing_manual_attendance_blocks_confirmation(): void
    {
        [, , $session, $service] = $this->departure();
        foreach (['completed', 'cancelled'] as $status) {
            DB::table('work_sessions')->where('id', $session)->update(['status' => $status]);
            $this->postJson('/api/v1/portal/services/'.$service.'/board', $this->gps())->assertConflict();
        }
        DB::table('work_sessions')->where('id', $session)->update(['status' => 'open']);
        DB::table('attendance_events')->where('work_session_id', $session)->delete();
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.services.0.can_confirm_boarding', false);
        $this->postJson('/api/v1/portal/services/'.$service.'/board', $this->gps())->assertConflict();
        $this->assertDatabaseCount('service_events', 1);
    }

    public function test_replay_preserves_the_original_evidence_after_gps_expires_and_session_closes(): void
    {
        [, , $session, $service] = $this->departure();
        $input = $this->gps();
        $first = $this->postJson('/api/v1/portal/services/'.$service.'/board', $input)->assertCreated();
        $this->travel(5)->minutes();
        DB::table('work_sessions')->where('id', $session)->update(['status' => 'completed']);
        $this->postJson('/api/v1/portal/services/'.$service.'/board', $input)->assertOk()->assertJsonPath('data.replayed', true)
            ->assertJsonPath('data.id', $first->json('data.id'))->assertJsonPath('data.boarded_at', $first->json('data.boarded_at'));
        $this->postJson('/api/v1/portal/services/'.$service.'/board', array_replace($input, ['accuracy_meters' => 10]))->assertConflict();
        $this->postJson('/api/v1/portal/services/'.$service.'/board', $this->gps())->assertConflict();
        $this->assertDatabaseCount('service_events', 2);
        $this->assertDatabaseCount('audit_logs', 3);
    }

    public function test_user_must_still_be_selected_even_when_replaying_an_accepted_request(): void
    {
        [, , , $service] = $this->departure();
        $input = $this->gps();
        $this->postJson('/api/v1/portal/services/'.$service.'/board', $input)->assertCreated();
        $other = Passenger::factory()->create();
        DB::table('work_session_services')->where('id', $service)->update(['passenger_id' => $other->id]);
        $this->postJson('/api/v1/portal/services/'.$service.'/board', $input)->assertNotFound();
        $this->assertDatabaseCount('service_events', 2);
    }

    public function test_stale_future_or_invalid_gps_and_injected_fields_never_create_confirmation(): void
    {
        [, , , $service] = $this->departure();
        foreach ([-61, 11] as $seconds) {
            $input = array_replace($this->gps(), ['captured_at' => now('UTC')->addSeconds($seconds)->format('Y-m-d\TH:i:s.v\Z')]);
            $this->postJson('/api/v1/portal/services/'.$service.'/board', $input)->assertUnprocessable()->assertJsonValidationErrors('captured_at');
        }
        $this->postJson('/api/v1/portal/services/'.$service.'/board', array_replace($this->gps(), ['latitude' => 91]))->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->postJson('/api/v1/portal/services/'.$service.'/board', $this->gps() + ['recorded_at' => '2020-01-01', 'event_type' => 'user_dropped_off', 'passenger_id' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors(['recorded_at', 'event_type', 'passenger_id']);
        $this->postJson('/api/v1/portal/services/'.$service.'/board', array_replace($this->gps(), ['idempotency_key' => DB::table('service_events')->where('event_type', 'drive_in')->value('idempotency_key')]))->assertConflict();
        $this->assertDatabaseCount('service_events', 1);
    }

    public function test_open_overnight_service_remains_confirmable_without_backdating_attendance(): void
    {
        [, , $session, $service] = $this->departure();
        $this->travel(1)->days();
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.services.0.service_date', '2026-11-28')->assertJsonPath('data.services.0.can_confirm_boarding', true);
        $this->postJson('/api/v1/portal/services/'.$service.'/board', $this->gps())->assertCreated()->assertJsonPath('data.boarded_at', now('UTC')->toISOString());
        $this->assertSame('2026-11-28', DB::table('work_sessions')->find($session)->service_date);
    }

    public function test_audit_failure_rolls_back_confirmation_and_session_version(): void
    {
        [, , $session, $service] = $this->departure();
        AuditLog::creating(function (): void {
            throw new RuntimeException('Audit unavailable');
        });
        try {
            $this->postJson('/api/v1/portal/services/'.$service.'/board', $this->gps())->assertServerError();
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertDatabaseCount('service_events', 1);
        $this->assertSame(2, (int) DB::table('work_sessions')->find($session)->lock_version);
    }
}
