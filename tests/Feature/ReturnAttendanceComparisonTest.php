<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\ServiceStandard;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReturnAttendanceComparisonTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-11-30 12:00:00 Asia/Jakarta');
    }

    private function scenario(string $nik, ?int $late = 10): int
    {
        $this->seed(ScenarioSeeder::class);
        DB::table('locations')->update(['return_late_tolerance_minutes' => $late]);
        $this->actingAs(User::where('nik', 'IT001')->firstOrFail());

        return (int) DB::table('work_sessions as w')->join('drivers as d', 'd.id', '=', 'w.driver_id')->join('users as u', 'u.id', '=', 'd.user_id')->where('u.nik', $nik)->value('w.id');
    }

    /** @return array<string, mixed> */
    private function gps(): array
    {
        return ['latitude' => 0, 'longitude' => 0, 'accuracy_meters' => 5, 'captured_at' => now('UTC')->format('Y-m-d\TH:i:s.v\Z'), 'idempotency_key' => (string) Str::uuid()];
    }

    public function test_old_record_uses_current_limits_in_both_list_and_detail_without_modifying_attendance(): void
    {
        $id = $this->scenario('DRV004', late: 30);
        $before = DB::table('work_sessions')->find($id);
        $events = DB::table('attendance_events')->get()->toArray();
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.return_comparison.status', 'within')->assertJsonPath('data.return_comparison.deviation_minutes', 30);
        DB::table('locations')->update(['return_late_tolerance_minutes' => 29]);
        $detail = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.return_comparison.status', 'late')->assertJsonPath('data.return_comparison.needs_attention', true)->json('data.return_comparison');
        $this->getJson('/api/v1/admin/attendance?q=DRV004')->assertOk()->assertJsonPath('data.0.return_comparison', $detail);
        $this->assertEquals($before, DB::table('work_sessions')->find($id));
        $this->assertEquals($events, DB::table('attendance_events')->get()->toArray());
    }

    public function test_faster_return_never_gets_attention_even_with_zero_or_unconfigured_late_limit(): void
    {
        $id = $this->scenario('DRV014', late: 0);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.return_comparison.deviation_minutes', -25)->assertJsonPath('data.return_comparison.status', 'within')->assertJsonPath('data.return_comparison.needs_attention', false)->assertJsonMissingPath('data.return_comparison.early_tolerance_minutes');
        DB::table('locations')->update(['return_late_tolerance_minutes' => null]);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertJsonPath('data.return_comparison.status', 'within')->assertJsonPath('data.return_comparison.needs_attention', false);
    }

    public function test_unconfigured_limit_does_not_invent_a_violation(): void
    {
        $id = $this->scenario('DRV004', late: null);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.return_comparison.deviation_minutes', 30)->assertJsonPath('data.return_comparison.status', 'unconfigured')->assertJsonPath('data.return_comparison.needs_attention', false);
    }

    public function test_same_mess_uses_zero_standard_and_delay_is_measured_from_user_dropoff(): void
    {
        $id = $this->scenario('DRV003', late: 5);
        $event = DB::table('attendance_events')->where('work_session_id', $id)->where('event_type', 'clock_out')->first();
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertJsonPath('data.return_comparison.basis', 'MESS')->assertJsonPath('data.return_comparison.standard_minutes', 0)->assertJsonPath('data.return_comparison.actual_minutes', 0)->assertJsonPath('data.return_comparison.status', 'within');
        DB::table('attendance_events')->where('id', $event->id)->update(['recorded_at' => CarbonImmutable::parse($event->recorded_at, 'UTC')->addMinutes(7)]);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertJsonPath('data.return_comparison.actual_minutes', 7)->assertJsonPath('data.return_comparison.deviation_minutes', 7)->assertJsonPath('data.return_comparison.status', 'late');
    }

    public function test_return_to_another_official_site_does_not_reuse_the_clock_in_location(): void
    {
        $id = $this->scenario('DRV001');
        $target = Location::factory()->create(['name' => 'AST tujuan lain', 'return_late_tolerance_minutes' => 5]);
        $clockOut = DB::table('attendance_events')->where('work_session_id', $id)->where('event_type', 'clock_out');
        $clockOut->update([
            'location_id' => $target->id,
            'location_snapshot' => json_encode(['name' => $target->name, 'type' => 'AST'], JSON_THROW_ON_ERROR),
            'recorded_at' => CarbonImmutable::parse($clockOut->value('recorded_at'), 'UTC')->addMinutes(10),
        ]);
        $this->getJson('/api/v1/admin/attendance/'.$id)
            ->assertJsonPath('data.return_comparison.destination_name', 'AST tujuan lain')
            ->assertJsonPath('data.return_comparison.standard_minutes', 30)
            ->assertJsonPath('data.return_comparison.tolerance_minutes', 5)
            ->assertJsonPath('data.return_comparison.deviation_minutes', 10)
            ->assertJsonPath('data.return_comparison.status', 'late');
        DB::table('attendance_events')->where('work_session_id', $id)->where('event_type', 'clock_out')->update(['location_snapshot' => json_encode(['name' => 'MESS lain', 'type' => 'MESS'], JSON_THROW_ON_ERROR)]);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertJsonPath('data.return_comparison.reason', 'missing_standard')->assertJsonPath('data.return_comparison.standard_minutes', null)->assertJsonPath('data.return_comparison.needs_attention', false);
    }

    public function test_missing_historical_standard_is_not_filled_using_the_current_master(): void
    {
        $id = $this->scenario('DRV001');
        $service = DB::table('work_session_services')->where('work_session_id', $id)->where('phase', 'return')->first();
        $snapshot = json_decode($service->selection_snapshot, true);
        unset($snapshot['return_minutes']);
        DB::table('work_session_services')->where('id', $service->id)->update(['selection_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertJsonPath('data.return_comparison.reason', 'missing_standard')->assertJsonPath('data.return_comparison.standard_minutes', null)->assertJsonPath('data.return_comparison.actual_minutes', 30);
    }

    public function test_missing_dropoff_uncertain_location_and_invalid_time_order_are_not_marked_normal(): void
    {
        $id = $this->scenario('DRV001');
        $serviceId = DB::table('work_session_services')->where('work_session_id', $id)->where('phase', 'return')->value('id');
        $event = DB::table('service_events')->where('work_session_service_id', $serviceId)->where('event_type', 'user_dropped_off')->first();
        $clockOut = DB::table('attendance_events')->where('work_session_id', $id)->where('event_type', 'clock_out')->first();
        DB::table('service_events')->where('id', $event->id)->update(['recorded_at' => CarbonImmutable::parse($clockOut->recorded_at, 'UTC')->addMinute()]);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertJsonPath('data.return_comparison.reason', 'invalid_order');
        DB::table('service_events')->where('id', $event->id)->update(['recorded_at' => $event->recorded_at]);
        DB::table('attendance_events')->where('id', $clockOut->id)->update(['location_id' => null, 'location_snapshot' => '{"status":"uncertain","nearest_location":{"name":"AST 1"}}']);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertJsonPath('data.return_comparison.reason', 'missing_location')->assertJsonPath('data.return_comparison.destination_name', null);
        DB::table('service_events')->where('id', $event->id)->delete();
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertJsonPath('data.return_comparison.reason', 'missing_dropoff')->assertJsonPath('data.return_comparison.status', 'unavailable');
    }

    public function test_mess_user_returning_to_another_mess_or_ast_never_inherits_a_zero_route_standard(): void
    {
        $id = $this->scenario('DRV003');
        foreach (['MESS', 'AST'] as $type) {
            $target = Location::factory()->create(['type' => $type, 'name' => 'Tujuan lain']);
            DB::table('attendance_events')->where('work_session_id', $id)->where('event_type', 'clock_out')->update(['location_id' => $target->id, 'location_snapshot' => json_encode(['name' => $target->name, 'type' => $type], JSON_THROW_ON_ERROR)]);
            $this->getJson('/api/v1/admin/attendance/'.$id)->assertJsonPath('data.return_comparison.reason', 'missing_standard')->assertJsonPath('data.return_comparison.standard_minutes', null);
        }
    }

    public function test_return_comparison_uses_actual_events_across_days_even_when_recognized_end_differs(): void
    {
        $id = $this->scenario('DRV001');
        DB::table('attendance_events')->where('work_session_id', $id)->where('event_type', 'clock_out')->update(['recorded_at' => '2026-11-30 23:00:00']);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertJsonPath('data.service_date', '2026-11-29')
            ->assertJsonPath('data.return_comparison.actual_minutes', 2220)
            ->assertJsonPath('data.return_comparison.target_arrival_at', '2026-11-29T10:30:00.000000Z')
            ->assertJsonPath('data.return_comparison.deviation_minutes', 2190)
            ->assertJsonPath('data.return_comparison.status', 'late')
            ->assertJsonPath('data.times.recognized.duration_minutes', 720);
    }

    public function test_open_session_remains_pending_without_an_invented_clock_out(): void
    {
        $id = $this->scenario('DRV011');
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertJsonPath('data.return_comparison.status', 'pending')->assertJsonPath('data.return_comparison.actual_minutes', null)->assertJsonPath('data.return_comparison.needs_attention', false);
    }

    public function test_open_mess_return_is_flagged_only_after_the_mess_limit_and_has_no_final_delta(): void
    {
        $id = $this->scenario('DRV003', late: 5);
        $location = DB::table('attendance_events')->where('work_session_id', $id)->where('event_type', 'clock_out')->value('location_id');
        DB::table('locations')->where('id', $location)->update(['return_late_tolerance_minutes' => 30]);
        DB::table('work_sessions')->where('id', $id)->update(['status' => 'open']);
        DB::table('attendance_events')->where('work_session_id', $id)->where('event_type', 'clock_out')->delete();
        $service = DB::table('work_session_services')->where('work_session_id', $id)->where('phase', 'return')->value('id');
        $dropoff = CarbonImmutable::parse(DB::table('service_events')->where('work_session_service_id', $service)->where('event_type', 'user_dropped_off')->value('recorded_at'), 'UTC');
        $deadline = $dropoff->addMinutes(30);

        $this->travelTo($deadline);
        $this->getJson('/api/v1/admin/attendance/'.$id)
            ->assertJsonPath('data.return_comparison.status', 'pending')
            ->assertJsonPath('data.return_comparison.basis', 'MESS')
            ->assertJsonPath('data.return_comparison.warning_at', $deadline->toISOString());

        $this->travelTo($deadline->addSecond());
        $detail = $this->getJson('/api/v1/admin/attendance/'.$id)
            ->assertJsonPath('data.return_comparison.status', 'pending_late')
            ->assertJsonPath('data.return_comparison.needs_attention', true)
            ->assertJsonPath('data.return_comparison.deviation_minutes', null)
            ->assertJsonPath('data.return_comparison.clock_out_at', null)
            ->assertJsonPath('data.review_actions.can_accept', false)
            ->json('data.return_comparison');
        $this->getJson('/api/v1/admin/attendance?q=DRV003')->assertJsonPath('data.0.return_comparison', $detail);
    }

    public function test_clock_out_captures_the_standard_once_and_policy_changes_reassess_the_existing_record(): void
    {
        $this->travelTo('2026-11-30 05:20:00 Asia/Jakarta');
        $driver = Driver::factory()->create();
        $passenger = Passenger::factory()->create();
        $standard = ServiceStandard::factory()->create(['passenger_id' => $passenger->id, 'return_minutes' => 30]);
        $site = Location::factory()->create(['latitude' => 0, 'longitude' => 0, 'return_late_tolerance_minutes' => 5]);
        $this->actingAs($driver->user);
        $session = $this->postJson('/api/v1/portal/clock-in', $this->gps())->assertCreated()->json('data.work_session_id');
        $selection = ['work_session_id' => $session, 'vehicle_id' => $driver->default_vehicle_id, 'passenger_id' => $passenger->id, 'origin_type' => 'AST'];
        $departure = $this->postJson('/api/v1/portal/departure/drive-in', $this->gps() + $selection)->assertCreated()->json('data.id');
        $this->flushSession();
        $this->actingAs($passenger->user);
        $this->postJson('/api/v1/portal/services/'.$departure.'/board', $this->gps())->assertCreated();
        $this->travelTo('2026-11-30 16:00:00 Asia/Jakarta');
        $this->flushSession();
        $this->actingAs($driver->user);
        $return = $this->postJson('/api/v1/portal/return/drive-in', $this->gps() + $selection)->assertCreated()->json('data.id');
        $this->travelTo('2026-11-30 17:00:00 Asia/Jakarta');
        $this->flushSession();
        $this->actingAs($passenger->user);
        $this->postJson('/api/v1/portal/services/'.$return.'/drop-off', $this->gps())->assertCreated();
        $this->flushSession();
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/admin/attendance/'.$session)->assertOk()
            ->assertJsonPath('data.return_comparison.status', 'pending')
            ->assertJsonPath('data.return_comparison.target_arrival_at', '2026-11-30T10:30:00.000000Z')
            ->assertJsonPath('data.return_comparison.warning_at', '2026-11-30T10:35:00.000000Z')
            ->assertJsonPath('data.return_comparison.clock_out_at', null);
        $this->travelTo('2026-11-30 17:35:00 Asia/Jakarta');
        $this->getJson('/api/v1/admin/attendance/'.$session)
            ->assertJsonPath('data.return_comparison.status', 'pending');
        $this->travelTo('2026-11-30 17:36:00 Asia/Jakarta');
        $this->getJson('/api/v1/admin/attendance/'.$session)
            ->assertJsonPath('data.return_comparison.status', 'pending_late')
            ->assertJsonPath('data.return_comparison.overdue_minutes', 1)
            ->assertJsonPath('data.return_comparison.needs_attention', true)
            ->assertJsonPath('data.review_actions.can_accept', false);
        $this->travelTo('2026-11-30 17:45:59 Asia/Jakarta');
        $this->flushSession();
        $this->actingAs($driver->user);
        $fix = $this->gps();
        $this->postJson('/api/v1/portal/sessions/'.$session.'/clock-out', $fix)->assertCreated()->assertJsonPath('data.duration_minutes', 735);
        $stored = DB::table('work_sessions')->find($session)->calculation_snapshot;
        $snapshot = json_decode($stored, true)['return_comparison'];
        $this->assertSame(30, $snapshot['standard_minutes']);
        $this->assertSame(45, $snapshot['actual_minutes']);
        $this->assertSame(15, $snapshot['deviation_minutes']);
        $standard->update(['return_minutes' => 99]);
        $this->flushSession();
        $this->actingAs(User::factory()->it()->create());
        $site->update(['return_late_tolerance_minutes' => 10]);
        $this->getJson('/api/v1/admin/attendance/'.$session)->assertJsonPath('data.return_comparison.status', 'late')->assertJsonPath('data.return_comparison.standard_minutes', 30);
        $site->update(['return_late_tolerance_minutes' => 20]);
        $this->getJson('/api/v1/admin/attendance/'.$session)->assertJsonPath('data.return_comparison.status', 'within');
        $this->assertSame($stored, DB::table('work_sessions')->find($session)->calculation_snapshot);
        $this->flushSession();
        $this->actingAs($driver->user);
        $this->postJson('/api/v1/portal/sessions/'.$session.'/clock-out', $fix)->assertOk()->assertJsonPath('data.replayed', true);
        $this->assertDatabaseCount('attendance_events', 2);
        $this->assertSame($stored, DB::table('work_sessions')->find($session)->calculation_snapshot);
    }
}
