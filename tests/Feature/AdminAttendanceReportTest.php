<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\User;
use App\Models\WorkSession;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminAttendanceReportTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-12-01 00:15:00 Asia/Jakarta');
        $this->withoutVite();
    }

    public function test_report_access_requires_its_own_permission_and_active_admin(): void
    {
        $url = '/api/v1/admin/reports/attendance/daily';
        $this->getJson($url)->assertUnauthorized();
        $this->actingAs(User::factory()->driver()->create())->getJson($url)->assertForbidden();
        $this->flushSession();
        $ga = User::factory()->ga()->create();
        $this->actingAs($ga);
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'attendance.view']);
        $this->getJson($url)->assertForbidden();
        $this->get('/admin/ga/reports')->assertNotFound();
        DB::table('role_permissions')->where('role', 'ga')->update(['ability' => 'reports.view']);
        $this->get('/admin/ga/reports')->assertOk()
            ->assertSee('Rekap harian')->assertSee('Rekap bulanan')
            ->assertSee('/admin/ga/reports/attendance/__id__', false);
        $this->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('meta.date_from', '2026-12-01')->assertJsonPath('meta.date_to', '2026-12-01')
            ->assertJsonPath('meta.duration_minutes', null)->assertJsonCount(0, 'data');
        $ga->forceFill(['is_active' => false])->save();
        $this->getJson($url)->assertUnauthorized();
    }

    public function test_daily_report_shows_recognized_times_across_midnight_and_excludes_open_hours(): void
    {
        $driver = Driver::factory()->for(User::factory()->driver()->create(['nik' => 'DRV-REP01']))->create();
        WorkSession::factory()->for($driver)->create([
            'service_date' => '2026-11-30', 'status' => 'completed',
            'calculated_start_at' => '2026-11-30T09:00:00Z', 'calculated_duration_minutes' => 540,
            'recognized_start_at' => '2026-11-30T08:30:00Z', 'recognized_end_at' => '2026-11-30T18:00:00Z',
            'recognized_duration_minutes' => 570,
        ]);
        WorkSession::factory()->for($driver)->create([
            'service_date' => '2026-11-29', 'status' => 'open', 'recognized_duration_minutes' => 75,
        ]);
        WorkSession::factory()->for($driver)->create([
            'service_date' => '2026-11-28', 'status' => 'cancelled', 'recognized_duration_minutes' => 240,
        ]);
        WorkSession::factory()->create(['service_date' => '2026-11-30']);

        $this->actingAs(User::factory()->it()->create())
            ->getJson('/api/v1/admin/reports/attendance/daily?date_from=2026-11-28&date_to=2026-11-30&q=DRV-REP01')
            ->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPaths([
                'data.0.service_date' => '2026-11-30',
                'data.0.start_at' => '2026-11-30T08:30:00.000000Z',
                'data.0.end_at' => '2026-11-30T18:00:00.000000Z',
                'data.0.duration_minutes' => 570,
                'data.1.duration_minutes' => null,
                'meta.duration_minutes' => 570,
            ])->assertJsonMissingPaths(['data.0.latitude', 'data.0.calculated_start_at']);
    }

    public function test_monthly_report_groups_matching_driver_hours_and_retains_totals_across_pages(): void
    {
        $driver = Driver::factory()->create();
        foreach (['11' => 720, '22' => 825] as $day => $minutes) {
            WorkSession::factory()->for($driver)->create([
                'service_date' => '2026-11-'.$day, 'status' => 'completed', 'recognized_duration_minutes' => $minutes,
            ]);
        }
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-12-01', 'status' => 'completed', 'recognized_duration_minutes' => 400]);
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-23']);
        WorkSession::factory()->count(10)->create(['service_date' => '2026-11-30', 'status' => 'completed', 'recognized_duration_minutes' => 60]);
        $this->actingAs(User::factory()->it()->create());
        $url = '/api/v1/admin/reports/attendance/monthly?month=2026-11&sort=duration_minutes&direction=desc';
        $this->getJson($url)->assertOk()->assertJsonCount(10, 'data')
            ->assertJsonPaths([
                'data.0.driver.id' => (string) $driver->id,
                'data.0.work_days' => 2,
                'data.0.duration_minutes' => 1545,
                'meta.duration_minutes' => 2145,
                'meta.total' => 11,
                'meta.date_from' => '2026-11-01',
                'meta.date_to' => '2026-11-30',
            ]);
        $this->getJson($url.'&page=2')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.duration_minutes', 2145);
        $this->getJson($url.'&driver_id='.$driver->id)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.duration_minutes', 1545);
    }

    public function test_report_rejects_invalid_dates_and_unlisted_sort_columns(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/admin/reports/attendance/daily?date_from=2026-12-02&date_to=2026-12-01&sort=salary')
            ->assertUnprocessable()->assertJsonValidationErrors(['date_to', 'sort']);
        $this->getJson('/api/v1/admin/reports/attendance/monthly?month=2026-13')
            ->assertUnprocessable()->assertJsonValidationErrors('month');
        $this->getJson('/api/v1/admin/reports/attendance/monthly?date_from=2026-12-03&date_to=2026-12-01')
            ->assertUnprocessable()->assertJsonValidationErrors('date_to');
        $this->getJson('/api/v1/admin/reports/attendance/weekly')->assertNotFound();
    }

    public function test_monthly_detail_and_list_share_the_same_cross_month_range(): void
    {
        $driver = Driver::factory()->create();
        foreach (['2026-11-28' => 100, '2026-11-29' => 480, '2026-12-02' => 420, '2026-12-03' => 200] as $date => $minutes) {
            WorkSession::factory()->for($driver)->create([
                'service_date' => $date, 'status' => 'completed', 'recognized_duration_minutes' => $minutes,
            ]);
        }
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-12-01', 'status' => 'open']);
        WorkSession::factory()->create(['service_date' => '2026-12-01', 'status' => 'completed', 'recognized_duration_minutes' => 360]);
        $ga = User::factory()->ga()->create();
        $this->actingAs($ga);
        $range = 'date_from=2026-11-29&date_to=2026-12-02';
        $detailUrl = '/admin/ga/reports/monthly/'.$driver->id.'?'.$range;

        $this->get($detailUrl)->assertForbidden();
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'reports.view']);

        $this->get($detailUrl)->assertOk()
            ->assertSee('Detail rekap bulanan')->assertSee('Rincian per hari')
            ->assertSee($driver->user->nik);
        $this->getJson('/api/v1/admin/reports/attendance/monthly?'.$range.'&sort=duration_minutes&direction=desc')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPaths([
                'data.0.driver.id' => (string) $driver->id,
                'data.0.duration_minutes' => 900,
                'data.0.work_days' => 2,
                'meta.duration_minutes' => 1260,
            ]);
        $this->getJson('/api/v1/admin/reports/attendance/daily?'.$range.'&driver_id='.$driver->id)
            ->assertOk()->assertJsonCount(3, 'data')->assertJsonPaths([
                'data.0.service_date' => '2026-12-02',
                'data.1.status' => 'open',
                'data.2.service_date' => '2026-11-29',
                'meta.duration_minutes' => 900,
                'meta.work_days' => 2,
                'meta.open_days' => 1,
            ]);
    }

    public function test_report_only_ga_can_open_daily_detail_with_recorded_and_recognized_times(): void
    {
        $this->seed(ScenarioSeeder::class);
        DB::table('role_permissions')->where('ability', 'attendance.view')->delete();
        $this->actingAs(User::query()->where('nik', 'GA001')->sole());
        $driver = User::query()->where('nik', 'DRV001')->sole()->driver;
        $session = WorkSession::query()->where('driver_id', $driver->id)->sole();

        $this->get('/admin/ga/reports/attendance/'.$session->id)->assertOk()
            ->assertSee('Detail laporan harian')->assertSee('Kembali ke Laporan')
            ->assertSee('id="admin-attendance-report-detail"', false)
            ->assertDontSee('id="admin-attendance-detail"', false);
        $this->get('/admin/ga/attendance/'.$session->id)->assertForbidden();
        $this->getJson('/api/v1/admin/reports/attendance/detail/'.$session->id)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPaths([
                'data.id' => (string) $session->id,
                'data.driver.nik' => 'DRV001',
                'data.recorded.start_at' => '2026-11-29T22:15:00.000000Z',
                'data.start_at' => '2026-11-29T22:30:00.000000Z',
                'data.duration_minutes' => 720,
                'data.times.actual.duration_minutes' => 735,
                'data.times.recognized.duration_minutes' => 720,
                'data.timeline.0.location_name' => 'AST 1',
                'data.timeline.5.type' => 'clock_out',
                'data.return_comparison.deviation_minutes' => 0,
            ])->assertJsonCount(6, 'data.timeline')->assertJsonCount(2, 'data.services')
            ->assertJsonMissingPaths(['data.timeline.0.gps', 'data.services.0.user.nik', 'data.review_actions', 'data.correction_actions']);
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'attendance.view']);
        $this->getJson('/api/v1/admin/reports/attendance/detail/'.$session->id)->assertOk()
            ->assertJsonPath('data.timeline.0.gps.latitude', -6.9)
            ->assertJsonMissingPath('data.correction_actions');
        $this->getJson('/api/v1/admin/reports/attendance/detail/999999')->assertNotFound();
        $this->get('/admin/ga/reports/attendance/999999')->assertNotFound();
        DB::table('role_permissions')->where('ability', 'reports.view')->delete();
        $this->getJson('/api/v1/admin/reports/attendance/detail/'.$session->id)->assertForbidden();
        $this->get('/admin/ga/reports/attendance/'.$session->id)->assertForbidden();
    }
}
