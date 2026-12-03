<?php

namespace Tests\Feature;

use App\DriveInAvailability;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClockOutTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-11-30 05:15:17 Asia/Jakarta');
    }

    /** @return array<string, mixed> */
    private function gps(): array
    {
        return ['latitude' => 0, 'longitude' => 0, 'accuracy_meters' => 5, 'captured_at' => now('UTC')->format('Y-m-d\TH:i:s.v\Z'), 'idempotency_key' => (string) Str::uuid()];
    }

    /** @return array{Driver, string, string, Location} */
    private function ready(string $origin = 'AST', bool $dropoff = true): array
    {
        if ($origin === 'MESS') {
            $this->travelTo('2026-11-30 05:45:00 Asia/Jakarta');
        }
        $driver = Driver::factory()->create();
        $passenger = $origin === 'MESS' ? Passenger::factory()->mess()->create() : Passenger::factory()->create();
        $site = Location::factory()->create(['latitude' => 0, 'longitude' => 0, 'type' => $origin, 'clock_in_time' => $origin === 'MESS' ? '06:00:00' : '05:30:00']);
        $this->actingAs($driver->user);
        $session = $this->postJson('/api/v1/portal/clock-in', $this->gps())->assertCreated()->json('data.work_session_id');
        $departure = $this->postJson('/api/v1/portal/departure/drive-in', $this->gps() + ['work_session_id' => $session, 'passenger_id' => $passenger->id, 'vehicle_id' => $driver->default_vehicle_id, 'origin_type' => $passenger->default_origin_type, 'mess_location_id' => $passenger->mess_location_id])->assertCreated()->json('data.id');
        $this->flushSession();
        $this->actingAs($passenger->user);
        $this->postJson('/api/v1/portal/services/'.$departure.'/board', $this->gps())->assertCreated();
        $this->travelTo('2026-11-30 16:00:00 Asia/Jakarta');
        $this->flushSession();
        $this->actingAs($driver->user);
        $return = $this->postJson('/api/v1/portal/return/drive-in', $this->gps() + ['work_session_id' => $session, 'passenger_id' => $passenger->id, 'vehicle_id' => $driver->default_vehicle_id, 'origin_type' => $passenger->default_origin_type, 'mess_location_id' => $passenger->mess_location_id])->assertCreated()->json('data.id');
        if ($dropoff) {
            $this->flushSession();
            $this->actingAs($passenger->user);
            $this->postJson('/api/v1/portal/services/'.$return.'/drop-off', $this->gps())->assertCreated();
        }
        $this->flushSession();
        $this->actingAs($driver->user);

        return [$driver, $session, $return, $site];
    }

    /** @return array<string, array{string, int}> */
    public static function origins(): array
    {
        return ['AST' => ['AST', 720], 'MESS' => ['MESS', 690]];
    }

    #[DataProvider('origins')]
    public function test_manual_clock_out_uses_actual_time_and_complete_minutes_without_deducting_rest(string $origin, int $minutes): void
    {
        [$driver, $session, , $site] = $this->ready($origin);
        $before = DB::table('work_sessions')->find($session);
        $startEvent = DB::table('attendance_events')->where('work_session_id', $session)->first();
        $services = DB::table('service_events')->get()->toArray();
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.attendance.can_clock_out', true);
        $this->assertTrue((new DriveInAvailability)->vehicles()->where('held.vehicle_id', $driver->default_vehicle_id)->exists());
        $this->travelTo('2026-11-30 17:30:59 Asia/Jakarta');
        $fix = $this->gps();
        $result = $this->postJson('/api/v1/portal/sessions/'.$session.'/clock-out', $fix)->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.duration_minutes', $minutes)
            ->assertJsonPath('data.clock_out_at', '2026-11-30T10:30:59.000000Z')->assertJsonPath('data.location.name', $site->name)->assertJsonPath('data.replayed', false);
        $work = DB::table('work_sessions')->find($session);
        $this->assertSame('completed', $work->status);
        $this->assertSame($before->recognized_start_at, $work->recognized_start_at);
        $this->assertSame($before->calculated_start_at, $work->calculated_start_at);
        $this->assertSame($before->standard_start_at, $work->standard_start_at);
        $this->assertSame($minutes, $work->calculated_duration_minutes);
        $this->assertEquals($startEvent, DB::table('attendance_events')->find($startEvent->id));
        $this->assertEquals($services, DB::table('service_events')->get()->toArray());
        $event = DB::table('attendance_events')->find($result->json('data.id'));
        $this->assertSame($fix['captured_at'], CarbonImmutable::parse($event->location_captured_at, 'UTC')->format('Y-m-d\TH:i:s.v\Z'));
        $this->assertSame($fix['idempotency_key'], $event->idempotency_key);
        $this->assertEquals(0, $event->latitude);
        $this->assertSame('attendance.clock_out', DB::table('audit_logs')->orderByDesc('id')->value('action'));
        $this->assertFalse((new DriveInAvailability)->vehicles()->where('held.vehicle_id', $driver->default_vehicle_id)->exists());
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.attendance.status', 'completed')->assertJsonPath('data.attendance.can_clock_out', false)->assertJsonPath('data.attendance.duration_minutes', $minutes);
    }

    public function test_clock_out_can_use_a_different_official_location_without_changing_clock_in(): void
    {
        [, $session] = $this->ready();
        $site = Location::factory()->create(['latitude' => 1, 'longitude' => 1, 'name' => 'MESS tujuan']);
        $this->postJson('/api/v1/portal/sessions/'.$session.'/clock-out', array_replace($this->gps(), ['latitude' => 1, 'longitude' => 1]))->assertCreated()->assertJsonPath('data.location.name', 'MESS tujuan');
        $this->assertDatabaseHas('attendance_events', ['work_session_id' => $session, 'event_type' => 'clock_out', 'location_id' => $site->id]);
        $this->assertDatabaseMissing('attendance_events', ['work_session_id' => $session, 'event_type' => 'clock_in', 'location_id' => $site->id]);
    }

    public function test_outside_radius_is_rejected_without_closing_the_session_and_can_retry_inside(): void
    {
        [, $session] = $this->ready();
        $before = DB::table('work_sessions')->find($session);
        $auditCount = DB::table('audit_logs')->count();
        $url = '/api/v1/portal/sessions/'.$session.'/clock-out';
        $this->postJson($url, array_replace($this->gps(), ['latitude' => 45, 'longitude' => 45]))
            ->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->assertDatabaseMissing('attendance_events', ['event_type' => 'clock_out']);
        $this->assertEquals($before, DB::table('work_sessions')->find($session));
        $this->assertDatabaseCount('audit_logs', $auditCount);
        $this->postJson($url, $this->gps())->assertCreated()->assertJsonPath('data.location_status', 'inside');
    }

    public function test_uncertain_boundary_is_rejected_even_if_the_coordinate_is_inside(): void
    {
        [, $session, , $site] = $this->ready();
        $this->postJson('/api/v1/portal/sessions/'.$session.'/clock-out', array_replace($this->gps(), ['accuracy_meters' => $site->radius_meters + 10]))
            ->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->assertDatabaseMissing('attendance_events', ['event_type' => 'clock_out']);
        $this->assertDatabaseHas('work_sessions', ['id' => $session, 'status' => 'open', 'recognized_end_at' => null]);
    }

    public function test_clock_out_requires_an_official_location_to_be_configured(): void
    {
        [, $session] = $this->ready();
        DB::table('attendance_events')->where('work_session_id', $session)->update(['location_id' => null]);
        DB::table('service_standards')->delete();
        DB::table('passengers')->update(['mess_location_id' => null]);
        DB::table('locations')->delete();
        $this->postJson('/api/v1/portal/sessions/'.$session.'/clock-out', $this->gps())
            ->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->assertDatabaseMissing('attendance_events', ['event_type' => 'clock_out']);
        $this->assertDatabaseHas('work_sessions', ['id' => $session, 'status' => 'open', 'recognized_end_at' => null]);
    }

    public function test_overview_keeps_distinct_location_snapshots_times_and_actual_coordinates(): void
    {
        [, $session, , $start] = $this->ready();
        $start->update(['name' => 'Nama lokasi masuk baru']);
        $end = Location::factory()->mess()->create(['latitude' => 1, 'longitude' => 1, 'name' => 'MESS tujuan']);
        $fix = array_replace($this->gps(), ['latitude' => 1.0001, 'longitude' => 1.0001]);
        $this->postJson('/api/v1/portal/sessions/'.$session.'/clock-out', $fix)->assertCreated();
        $end->update(['name' => 'Nama lokasi pulang baru']);
        $this->getJson('/api/v1/portal/overview')->assertOk()
            ->assertJsonPath('data.attendance.clock_in_evidence.location_name', 'AST')
            ->assertJsonPath('data.attendance.clock_in_evidence.recorded_at', '2026-11-29T22:15:17.000000Z')
            ->assertJsonPath('data.attendance.clock_in_evidence.latitude', 0)
            ->assertJsonPath('data.attendance.clock_in_evidence.longitude', 0)
            ->assertJsonPath('data.attendance.clock_out_evidence.location_name', 'MESS tujuan')
            ->assertJsonPath('data.attendance.clock_out_evidence.recorded_at', '2026-11-30T09:00:00.000000Z')
            ->assertJsonPath('data.attendance.clock_out_evidence.latitude', 1.0001)
            ->assertJsonPath('data.attendance.clock_out_evidence.longitude', 1.0001)
            ->assertJsonPath('data.attendance.clock_out_evidence.accuracy_meters', 5)
            ->assertJsonPath('data.attendance.clock_out_evidence.location_captured_at', '2026-11-30T09:00:00.000000Z');
    }

    public function test_overnight_duration_is_not_capped_at_twenty_four_hours_or_moved_to_another_date(): void
    {
        [, $session] = $this->ready('MESS');
        $this->travelTo('2026-12-01 08:07:42 Asia/Jakarta');
        $this->postJson('/api/v1/portal/sessions/'.$session.'/clock-out', $this->gps())->assertCreated()->assertJsonPath('data.duration_minutes', 1567);
        $this->assertDatabaseHas('work_sessions', ['id' => $session, 'service_date' => '2026-11-30', 'status' => 'completed']);
    }

    public function test_existing_recognized_start_is_preserved_separately_from_calculated_start(): void
    {
        [, $session] = $this->ready();
        DB::table('work_sessions')->where('id', $session)->update(['recognized_start_at' => '2026-11-29 22:45:00']);
        $this->travelTo('2026-11-30 17:30:00 Asia/Jakarta');
        $this->postJson('/api/v1/portal/sessions/'.$session.'/clock-out', $this->gps())->assertCreated()->assertJsonPath('data.duration_minutes', 705);
        $this->assertDatabaseHas('work_sessions', ['id' => $session, 'calculated_duration_minutes' => 720, 'recognized_start_at' => '2026-11-29 22:45:00']);
    }

    public function test_missing_actual_dropoff_and_future_evidence_cannot_be_bypassed(): void
    {
        [, $session, $return] = $this->ready(dropoff: false);
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.attendance.can_clock_out', false);
        $this->postJson('/api/v1/portal/sessions/'.$session.'/clock-out', $this->gps())->assertConflict();
        DB::table('service_events')->insert(['work_session_service_id' => $return, 'recorded_by_user_id' => auth()->id(), 'event_type' => 'user_dropped_off', 'idempotency_key' => (string) Str::uuid(), 'recorded_at' => now('UTC')->addHour()->format('Y-m-d H:i:s'), 'received_at' => now('UTC'), 'latitude' => 0, 'longitude' => 0, 'accuracy_meters' => 5, 'location_captured_at' => now('UTC'), 'recorded_offline' => false, 'created_at' => now('UTC')]);
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.attendance.can_clock_out', false);
        $this->postJson('/api/v1/portal/sessions/'.$session.'/clock-out', $this->gps())->assertConflict();
        $this->assertDatabaseMissing('attendance_events', ['event_type' => 'clock_out']);
    }

    public function test_only_active_owning_driver_can_close_the_session(): void
    {
        [$driver, $session] = $this->ready();
        $url = '/api/v1/portal/sessions/'.$session.'/clock-out';
        $this->flushSession();
        auth()->forgetGuards();
        $this->postJson($url, $this->gps())->assertUnauthorized();
        foreach (['it', 'ga', 'user'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->postJson($url, $this->gps())->assertForbidden();
        }
        $this->flushSession();
        $this->actingAs(Driver::factory()->create()->user);
        $this->postJson($url, $this->gps())->assertNotFound();
        $this->flushSession();
        $this->actingAs($driver->user->forceFill(['is_active' => false]));
        $this->postJson($url, $this->gps())->assertUnauthorized();
        $this->assertDatabaseMissing('attendance_events', ['event_type' => 'clock_out']);
    }

    public function test_exact_replay_survives_stale_gps_and_duplicate_or_changed_payload_does_not_write_again(): void
    {
        [, $session] = $this->ready();
        $url = '/api/v1/portal/sessions/'.$session.'/clock-out';
        $fix = $this->gps();
        $first = $this->postJson($url, $fix)->assertCreated()->json('data');
        $version = DB::table('work_sessions')->find($session)->lock_version;
        $this->travel(2)->days();
        $this->postJson($url, $fix)->assertOk()->assertJsonPath('data.replayed', true)->assertJsonPath('data.id', $first['id'])->assertJsonPath('data.clock_out_at', $first['clock_out_at']);
        $this->postJson($url, array_replace($fix, ['latitude' => 1]))->assertConflict();
        $this->postJson($url, $this->gps())->assertConflict();
        $this->assertSame(1, DB::table('attendance_events')->where('event_type', 'clock_out')->count());
        $this->assertSame($version, DB::table('work_sessions')->find($session)->lock_version);
        $this->assertSame(1, DB::table('audit_logs')->where('action', 'attendance.clock_out')->count());
    }

    public function test_invalid_gps_and_injected_timestamps_are_rejected(): void
    {
        [, $session] = $this->ready();
        $url = '/api/v1/portal/sessions/'.$session.'/clock-out';
        foreach (['latitude' => 91, 'longitude' => -181, 'accuracy_meters' => -1, 'captured_at' => 'invalid'] as $key => $value) {
            $this->postJson($url, array_replace($this->gps(), [$key => $value]))->assertUnprocessable()->assertJsonValidationErrors($key);
        }
        foreach ([-61, 11] as $offset) {
            $this->postJson($url, array_replace($this->gps(), ['captured_at' => now('UTC')->addSeconds($offset)->format('Y-m-d\TH:i:s.v\Z')]))->assertUnprocessable()->assertJsonValidationErrors('captured_at');
        }
        foreach (['recorded_at', 'recognized_end_at', 'location_id', 'duration_minutes', 'event_type'] as $field) {
            $this->postJson($url, $this->gps() + [$field => 'injected'])->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $key = DB::table('attendance_events')->where('event_type', 'clock_in')->value('idempotency_key');
        $this->postJson($url, array_replace($this->gps(), ['idempotency_key' => $key]))->assertConflict();
        $this->assertDatabaseMissing('attendance_events', ['event_type' => 'clock_out']);
    }

    public function test_audit_failure_rolls_back_the_entire_clock_out(): void
    {
        [, $session] = $this->ready();
        $before = DB::table('work_sessions')->find($session);
        AuditLog::creating(function (): void {
            throw new \RuntimeException('Audit unavailable');
        });
        try {
            $this->postJson('/api/v1/portal/sessions/'.$session.'/clock-out', $this->gps())->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertDatabaseMissing('attendance_events', ['event_type' => 'clock_out']);
        $this->assertEquals($before, DB::table('work_sessions')->find($session));
    }

    public function test_cancelled_or_closed_sessions_and_missing_manual_clock_in_cannot_close(): void
    {
        [, $session] = $this->ready();
        foreach (['completed', 'cancelled'] as $status) {
            DB::table('work_sessions')->where('id', $session)->update(['status' => $status]);
            $this->postJson('/api/v1/portal/sessions/'.$session.'/clock-out', $this->gps())->assertConflict();
        }
        DB::table('work_sessions')->where('id', $session)->update(['status' => 'open']);
        DB::table('attendance_events')->where('work_session_id', $session)->delete();
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.attendance.can_clock_out', false);
        $this->postJson('/api/v1/portal/sessions/'.$session.'/clock-out', $this->gps())->assertConflict();
        $this->assertDatabaseMissing('attendance_events', ['event_type' => 'clock_out']);
    }

    public function test_calculated_future_start_never_produces_a_negative_duration_or_changes_the_click_time(): void
    {
        [, $session] = $this->ready();
        DB::table('work_sessions')->where('id', $session)->update(['recognized_start_at' => '2026-11-30 10:00:00', 'calculated_start_at' => '2026-11-30 10:00:00']);
        $this->postJson('/api/v1/portal/sessions/'.$session.'/clock-out', $this->gps())->assertCreated()
            ->assertJsonPath('data.clock_out_at', '2026-11-30T09:00:00.000000Z')->assertJsonPath('data.duration_minutes', 0);
    }
}
