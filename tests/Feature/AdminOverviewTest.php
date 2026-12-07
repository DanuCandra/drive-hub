<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkSession;
use Database\Seeders\DevelopmentSeeder;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminOverviewTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    public function test_summary_requires_authentication(): void
    {
        $this->getJson('/api/v1/admin/overview')->assertUnauthorized();
    }

    #[DataProvider('refusedRoles')]
    public function test_summary_refuses_mobile_roles_and_ga_without_permission(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]))->getJson('/api/v1/admin/overview')->assertForbidden();
    }

    /** @return array<string, array{string}> */
    public static function refusedRoles(): array
    {
        return ['Driver' => ['driver'], 'User' => ['user'], 'Security' => ['security'], 'GA without permission' => ['ga']];
    }

    public function test_summary_reports_an_empty_database_without_inventing_operational_activity(): void
    {
        $this->travelTo('2026-11-30 00:05:00 Asia/Jakarta');
        $response = $this->actingAs(User::factory()->it()->create())->getJson('/api/v1/admin/overview')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPaths([
                'data.drivers' => 0, 'data.active_drivers' => 0, 'data.users' => 0, 'data.vehicles' => 0, 'data.locations' => 0,
                'data.updated_at' => now('UTC')->toIso8601String(),
                'data.operations.open_sessions' => ['total' => 0, 'working' => 0, 'waiting_user' => 0, 'waiting_security' => 0, 'previous_days' => 0],
                'data.operations.completed_today' => 0, 'data.operations.work_minutes' => 0,
                'data.operations.days.0.date' => '2026-11-24',
                'data.operations.days.6.date' => '2026-11-30',
            ])->assertJsonCount(7, 'data.operations.days');
        $this->assertSame(array_fill(0, 7, null), array_column($response->json('data.operations.days'), 'minutes'));
    }

    public function test_summary_counts_come_from_current_master_records(): void
    {
        $this->seed(DevelopmentSeeder::class);
        $this->actingAs(User::query()->where('nik', 'GA001')->sole())->getJson('/api/v1/admin/overview')
            ->assertOk()->assertJsonPath('data.drivers', 15)->assertJsonPath('data.active_drivers', 15)->assertJsonPath('data.users', 8)
            ->assertJsonPath('data.vehicles', 16)->assertJsonPath('data.locations', 7)
            ->assertJsonMissingPath('data.services')->assertDontSee('password')->assertDontSee('Omura');
        Driver::factory()->for(User::factory()->driver()->inactive(), 'user')->create(['default_vehicle_id' => null]);
        Passenger::factory()->create();
        Vehicle::factory()->create();
        Location::factory()->create();
        $this->getJson('/api/v1/admin/overview?role=it&drivers=999')->assertOk()
            ->assertJsonPath('data.drivers', 16)->assertJsonPath('data.active_drivers', 15)->assertJsonPath('data.users', 9)
            ->assertJsonPath('data.vehicles', 17)->assertJsonPath('data.locations', 8);
        $this->assertDatabaseCount('work_sessions', 0);
    }

    public function test_revoked_ga_permission_and_disabled_accounts_lose_access_immediately(): void
    {
        $this->seed(DevelopmentSeeder::class);
        $account = User::query()->where('nik', 'GA001')->sole();
        $this->actingAs($account)->getJson('/api/v1/admin/overview')->assertOk();
        DB::table('role_permissions')->where('role', 'ga')->where('ability', 'dashboard.view')->delete();
        $this->getJson('/api/v1/admin/overview')->assertForbidden();
        $account->forceFill(['is_active' => false])->save();
        $this->getJson('/api/v1/admin/overview')->assertUnauthorized();
    }

    public function test_summary_does_not_accept_mutations(): void
    {
        $this->actingAs(User::factory()->it()->create())->postJson('/api/v1/admin/overview', ['drivers' => 999])
            ->assertMethodNotAllowed();
        $this->assertDatabaseCount('drivers', 0);
    }

    public function test_work_chart_uses_recognized_minutes_for_completed_days_in_wib(): void
    {
        $this->travelTo('2026-11-30 23:30:00 Asia/Jakarta');
        WorkSession::factory()->create([
            'service_date' => '2026-11-30', 'recognized_start_at' => '2026-11-30 04:00:00',
            'recognized_end_at' => '2026-11-30 08:30:00', 'recognized_duration_minutes' => 270,
        ]);
        WorkSession::factory()->create([
            'service_date' => '2026-11-30', 'recognized_start_at' => '2026-11-30 04:00:00',
            'recognized_end_at' => '2026-11-30 11:30:00', 'recognized_duration_minutes' => 450,
        ]);
        WorkSession::factory()->create(['service_date' => '2026-11-29', 'recognized_start_at' => '2026-11-29 00:00:00']);
        WorkSession::factory()->create([
            'service_date' => '2026-11-29', 'recognized_start_at' => '2026-11-29 16:00:00',
            'recognized_end_at' => '2026-11-29 17:10:00', 'recognized_duration_minutes' => 70,
        ]);
        WorkSession::factory()->create([
            'service_date' => '2026-11-23', 'recognized_start_at' => '2026-11-23 04:00:00',
            'recognized_end_at' => '2026-11-23 05:00:00', 'recognized_duration_minutes' => 60,
        ]);

        $this->actingAs(User::factory()->it()->create())->getJson('/api/v1/admin/overview')->assertOk()
            ->assertJsonPath('data.operations.completed_today', 2)
            ->assertJsonPath('data.operations.work_minutes', 790)
            ->assertJsonPath('data.operations.days.0', ['date' => '2026-11-24', 'started' => 0, 'completed' => 0, 'minutes' => null])
            ->assertJsonPath('data.operations.days.5', ['date' => '2026-11-29', 'started' => 2, 'completed' => 1, 'minutes' => 70])
            ->assertJsonPath('data.operations.days.6', ['date' => '2026-11-30', 'started' => 2, 'completed' => 2, 'minutes' => 720]);
    }

    public function test_open_sessions_include_older_dates_and_only_the_current_return_selection(): void
    {
        $this->travelTo('2026-11-30 12:00:00 Asia/Jakarta');
        $this->seed(ScenarioSeeder::class);
        WorkSession::factory()->create([
            'service_date' => '2026-11-10', 'recognized_start_at' => '2026-11-10 01:00:00',
        ]);
        $driver = User::query()->where('nik', 'DRV012')->sole()->driver;
        $session = $driver->workSessions()->sole();
        $current = DB::table('return_assignments')->where('work_session_id', $session->id)->sole();
        $superseded = (array) $current;
        unset($superseded['id']);
        DB::table('return_assignments')->insert(array_replace($superseded, [
            'destination_type' => 'AST',
            'passenger_id' => null,
            'idempotency_key' => Str::uuid()->toString(),
            'selected_at' => '2026-11-29 10:00:00',
            'superseded_at' => $current->selected_at,
        ]));

        $this->actingAs(User::query()->where('nik', 'IT001')->sole())->getJson('/api/v1/admin/overview')->assertOk()
            ->assertJsonPath('data.operations.open_sessions', [
                'total' => 4, 'working' => 2, 'waiting_user' => 1, 'waiting_security' => 1, 'previous_days' => 4,
            ])->assertJsonPath('data.operations.days.5.started', 3)
            ->assertJsonMissingPath('data.operations.open_sessions.driver');
    }

    public function test_ga_with_only_dashboard_permission_has_no_attendance_data_or_links(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->ga()->create());
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'dashboard.view']);

        $this->getJson('/api/v1/admin/overview')->assertOk()->assertJsonPath('data.operations', null);
        $this->get('/admin/ga')->assertOk()
            ->assertSee('id="admin-summary"', false)
            ->assertDontSee('data-summary-operations', false)->assertDontSee('weeklyEarningReports')->assertDontSee('Lihat sesi');
    }
}
