<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Database\Seeders\AttendanceReportYearSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DevelopmentScenarioSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-11-26 12:00:00 Asia/Jakarta');
    }

    public function test_scenarios_populate_domain_tables_but_leave_today_free(): void
    {
        $this->seed(ScenarioSeeder::class);

        $this->assertDatabaseCount('work_sessions', 15);
        $this->assertDatabaseCount('work_session_services', 29);
        $this->assertSame(0, DB::table('work_sessions')->where('service_date', '2026-11-26')->count());
        $this->assertDatabaseHas('work_sessions', ['service_date' => '2026-10-31']);
        foreach (['users', 'role_permissions', 'drivers', 'passengers', 'vehicles', 'locations', 'service_standards',
            'work_sessions', 'work_session_services', 'attendance_events', 'service_events',
            'early_attendance_requests', 'attendance_flags', 'attendance_notes', 'attendance_revisions', 'attendance_reviews',
            'audit_logs', 'sync_events', 'report_recipients', 'report_schedules', 'report_schedule_recipients', 'report_runs', 'report_deliveries'] as $table) {
            $this->assertGreaterThan(0, DB::table($table)->count(), $table);
        }
        $this->assertSame('2026-11-26 12:00:00', now('Asia/Jakarta')->format('Y-m-d H:i:s'));
    }

    public function test_manual_start_rules_and_corrections_match_known_examples(): void
    {
        $this->seed(ScenarioSeeder::class);

        $normal = $this->workSessionForNik('DRV001');
        $late = $this->workSessionForNik('DRV002');
        $mess = $this->workSessionForNik('DRV003');
        $corrected = $this->workSessionForNik('DRV007');
        $this->assertSame('2026-11-24 22:30:00.000000', $normal->recognized_start_at);
        $this->assertSame(720, $normal->recognized_duration_minutes);
        $this->assertSame('2026-11-24 22:45:00.000000', $late->recognized_start_at);
        $this->assertSame(705, $late->recognized_duration_minutes);
        $this->assertSame('2026-11-24 23:00:00.000000', $mess->recognized_start_at);
        $this->assertSame(660, $mess->recognized_duration_minutes);
        $this->assertSame(705, $corrected->calculated_duration_minutes);
        $this->assertSame(720, $corrected->recognized_duration_minutes);
        $this->assertDatabaseHas('attendance_events', ['work_session_id' => $corrected->id, 'event_type' => 'clock_in', 'recorded_at' => '2026-11-23 22:45:00.000000']);
        $this->assertDatabaseHas('attendance_revisions', ['work_session_id' => $corrected->id, 'before_duration_minutes' => 705, 'after_duration_minutes' => 720, 'notes' => null]);
    }

    public function test_year_report_history_contains_completed_and_comparable_ast_and_mess_sessions(): void
    {
        $this->travelTo('2026-12-03 15:00:00 Asia/Jakarta');
        $this->seed(AttendanceReportYearSeeder::class);

        $sessions = DB::table('work_sessions');
        $this->assertSame('2025-12-03', $sessions->min('service_date'));
        $this->assertSame('2026-12-03', $sessions->max('service_date'));
        $this->assertSame(0, (clone $sessions)->where('status', '!=', 'completed')->count());
        $count = $sessions->count();
        $this->assertDatabaseCount('attendance_events', $count * 2);
        $this->assertDatabaseCount('service_events', $count * 4);
        $this->assertDatabaseCount('work_session_services', $count * 2);
        $this->assertSame(0, DB::table('attendance_events')->whereColumn('distance_meters', '>', 'radius_meters_snapshot')->count());
        $this->assertSame(0, DB::table('attendance_events')->where('recorded_at', '>', now('UTC'))->count());

        $results = $sessions->pluck('calculation_snapshot')->map(fn (string $snapshot): array => json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR)['return_comparison']);
        $this->assertSame(['AST', 'MESS'], $results->pluck('basis')->unique()->sort()->values()->all());
        $this->assertTrue($results->every(fn (array $result): bool => $result['reason'] === null && $result['deviation_minutes'] === $result['actual_minutes'] - $result['standard_minutes']));
        $this->assertGreaterThan(0, DB::table('attendance_revisions')->count());
        $this->assertGreaterThan(0, DB::table('attendance_flags')->count());
    }

    public function test_missing_confirmation_is_not_replaced_by_a_fake_user_event(): void
    {
        $this->seed(ScenarioSeeder::class);
        $session = $this->workSessionForNik('DRV008');
        $departureId = DB::table('work_session_services')->where('work_session_id', $session->id)->where('phase', 'departure')->value('id');

        $this->assertDatabaseMissing('service_events', ['work_session_service_id' => $departureId, 'event_type' => 'user_boarded']);
        $this->assertDatabaseHas('attendance_reviews', ['work_session_id' => $session->id, 'action' => 'confirmation_exception_approved']);
        $this->assertDatabaseHas('attendance_flags', ['work_session_id' => $session->id, 'code' => 'missing_user_boarding', 'status' => 'accepted']);
        $audit = AuditLog::query()->where('action', 'attendance.confirmation_exception_approved')->sole();
        $this->assertSame($session->id, $audit->subject->id);
    }

    public function test_early_requests_and_incomplete_work_keep_their_distinct_states(): void
    {
        $this->seed(ScenarioSeeder::class);
        $pending = $this->workSessionForNik('DRV005');
        $approved = $this->workSessionForNik('DRV006');
        $open = $this->workSessionForNik('DRV011');

        $this->assertDatabaseHas('early_attendance_requests', ['work_session_id' => $pending->id, 'status' => 'pending', 'approved_start_at' => null]);
        $this->assertSame('2026-11-24 23:00:00.000000', $pending->recognized_start_at);
        $this->assertDatabaseHas('early_attendance_requests', ['work_session_id' => $approved->id, 'status' => 'approved', 'approved_start_at' => '2026-11-23 22:00:00.000000']);
        $this->assertSame(750, $approved->recognized_duration_minutes);
        $this->assertSame('open', $open->status);
        $this->assertNull($open->recognized_end_at);
        $this->assertNull($open->recognized_duration_minutes);
        $this->assertDatabaseMissing('attendance_events', ['work_session_id' => $open->id, 'event_type' => 'clock_out']);
    }

    public function test_actual_return_point_and_signed_deviations_are_consistent(): void
    {
        $this->seed(ScenarioSeeder::class);
        $changed = $this->workSessionForNik('DRV010');
        $events = DB::table('attendance_events')->where('work_session_id', $changed->id)->get()->keyBy('event_type');
        $snapshot = json_decode($changed->calculation_snapshot, true, flags: JSON_THROW_ON_ERROR);

        $this->assertNotSame($events['clock_in']->location_id, $events['clock_out']->location_id);
        $this->assertSame(0, $snapshot['standard_return_minutes']);
        $this->assertSame(0, $snapshot['return_deviation_minutes']);
        $this->assertDatabaseHas('attendance_flags', ['work_session_id' => $this->workSessionForNik('DRV004')->id, 'deviation_minutes' => 30, 'status' => 'open']);
        $this->assertDatabaseMissing('attendance_flags', ['work_session_id' => $this->workSessionForNik('DRV014')->id, 'code' => 'return_duration_deviation']);
        $this->assertDatabaseHas('attendance_flags', ['work_session_id' => $this->workSessionForNik('DRV015')->id, 'deviation_minutes' => 60, 'status' => 'accepted']);
        $services = DB::table('work_session_services')->where('work_session_id', $this->workSessionForNik('DRV013')->id)->get()->keyBy('phase');
        $this->assertNotSame($services['departure']->passenger_id, $services['return']->passenger_id);
    }

    public function test_offline_receipt_times_and_unaccepted_claims_remain_separate(): void
    {
        $this->seed(ScenarioSeeder::class);
        $sync = DB::table('sync_events')->where('status', 'accepted')->sole();
        $event = DB::table('attendance_events')->where('sync_event_id', $sync->id)->sole();

        $this->assertDatabaseCount('sync_events', 4);
        $this->assertSame($sync->client_event_id, $event->idempotency_key);
        $this->assertNotSame($event->recorded_at, $event->received_at);
        foreach (DB::table('sync_events')->whereIn('status', ['pending', 'rejected', 'conflict'])->get() as $claim) {
            $this->assertDatabaseMissing('attendance_events', ['sync_event_id' => $claim->id]);
            $this->assertDatabaseMissing('service_events', ['sync_event_id' => $claim->id]);
        }
    }

    public function test_rerun_preserves_master_edits_and_historical_evidence(): void
    {
        $this->seed(ScenarioSeeder::class);
        $counts = [];
        foreach (['users', 'vehicles', 'locations', 'work_sessions', 'attendance_events', 'service_events', 'sync_events', 'report_runs', 'report_deliveries'] as $table) {
            $counts[$table] = DB::table($table)->count();
        }
        $event = DB::table('attendance_events')->orderBy('id')->first();
        DB::table('vehicles')->where('id', 1)->update(['model' => 'Model Revisi']);
        DB::table('locations')->where('code', 'AST1')->update(['radius_meters' => 250]);
        DB::table('service_standards')->where('id', 1)->update(['return_minutes' => 55]);
        DB::table('locations')->where('code', 'AST1')->update(['return_late_tolerance_minutes' => 20]);

        $this->seed(DatabaseSeeder::class);
        $this->seed(ScenarioSeeder::class);

        foreach ($counts as $table => $count) {
            $this->assertDatabaseCount($table, $count);
        }
        $this->assertDatabaseHas('vehicles', ['id' => 1, 'model' => 'Model Revisi']);
        $this->assertDatabaseHas('locations', ['code' => 'AST1', 'radius_meters' => 250]);
        $this->assertDatabaseHas('service_standards', ['id' => 1, 'return_minutes' => 55]);
        $this->assertDatabaseHas('locations', ['code' => 'AST1', 'return_late_tolerance_minutes' => 20]);
        $this->assertSame($event->location_snapshot, DB::table('attendance_events')->where('id', $event->id)->value('location_snapshot'));
    }

    public function test_report_examples_send_nothing_and_have_no_fake_file_paths(): void
    {
        Mail::fake();
        Queue::fake();

        $this->seed(ScenarioSeeder::class);

        $this->assertDatabaseCount('report_runs', 2);
        $this->assertDatabaseCount('report_deliveries', 4);
        $this->assertSame(0, DB::table('report_schedules')->where('is_enabled', true)->count());
        $this->assertSame(0, DB::table('report_runs')->whereNotNull('file_path')->count());
        $this->assertSame(0, DB::table('report_deliveries')->whereNotNull('sent_at')->count());
        $this->assertDatabaseCount('jobs', 0);
        Mail::assertNothingSent();
        Queue::assertNothingPushed();
    }

    #[DataProvider('seedEntrypoints')]
    public function test_every_seed_entrypoint_refuses_production_before_writing(string $class): void
    {
        $this->app->instance('env', 'production');

        try {
            $this->app->make($class)->run();
            $this->fail('Development fixtures must not run in production.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('local or testing', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('locations', 0);
        $this->assertDatabaseCount('work_sessions', 0);
    }

    /** @return array<string, array{class-string}> */
    public static function seedEntrypoints(): array
    {
        $cases = [];
        foreach (['DatabaseSeeder', 'DevelopmentSeeder', 'AccountSeeder', 'LocationSeeder', 'VehicleSeeder', 'DriverSeeder',
            'PassengerSeeder', 'ServiceStandardSeeder', 'RolePermissionSeeder', 'ReportSettingSeeder', 'ScenarioSeeder',
            'AttendanceScenarioSeeder', 'ReportScenarioSeeder'] as $name) {
            $cases[$name] = ['Database\\Seeders\\'.$name];
        }

        return $cases;
    }

    private function workSessionForNik(string $nik): object
    {
        return DB::table('work_sessions')->select('work_sessions.*')
            ->join('drivers', 'drivers.id', '=', 'work_sessions.driver_id')
            ->join('users', 'users.id', '=', 'drivers.user_id')->where('users.nik', $nik)->sole();
    }
}
