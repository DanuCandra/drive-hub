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
                'data.drivers' => 0,
                'data.active_drivers' => 0,
                'data.inactive_drivers' => 0,
                'data.users' => 0,
                'data.active_users' => 0,
                'data.vehicles' => 0,
                'data.locations' => 0,
                'data.master_summary.ast_locations' => 0,
                'data.master_summary.mess_locations' => 0,
                'data.master_summary.admin_accounts' => 1,
                'data.updated_at' => now('UTC')->toIso8601String(),
                'data.operations.range' => '7d',
                'data.operations.period_start' => '2026-11-24',
                'data.operations.period_end' => '2026-11-30',
                'data.operations.open_sessions' => [
                    'total' => 0,
                    'working' => 0,
                    'waiting_user' => 0,
                    'waiting_security' => 0,
                    'previous_days' => 0,
                ],
                'data.operations.completed_today' => 0,
                'data.operations.work_minutes' => 0,
                'data.operations.avg_duration_minutes' => null,
                'data.operations.distribution' => [
                    'total' => 0,
                    'ast_completed' => 0,
                    'mess_completed' => 0,
                    'manual_completed' => 0,
                    'open_in_period' => 0,
                ],
                'data.operations.top_drivers' => [],
                'data.operations.top_locations' => [],
                'data.operations.routes' => ['active' => [], 'completed' => []],
                'data.operations.active_sessions' => [],
                'data.operations.recent_sessions' => [],
                'data.operations.days.0.date' => '2026-11-24',
                'data.operations.days.6.date' => '2026-11-30',
            ])->assertJsonCount(7, 'data.operations.days');
        $this->assertSame(array_fill(0, 7, null), array_column($response->json('data.operations.days'), 'minutes'));
    }

    public function test_summary_counts_come_from_current_master_records(): void
    {
        $this->seed(DevelopmentSeeder::class);
        $this->actingAs(User::query()->where('nik', 'GA001')->sole())->getJson('/api/v1/admin/overview')
            ->assertOk()
            ->assertJsonPath('data.drivers', 15)
            ->assertJsonPath('data.active_drivers', 15)
            ->assertJsonPath('data.inactive_drivers', 0)
            ->assertJsonPath('data.users', 8)
            ->assertJsonPath('data.active_users', 8)
            ->assertJsonPath('data.vehicles', 16)
            ->assertJsonPath('data.locations', 7)
            ->assertJsonPath('data.master_summary.drivers_without_vehicle', 0)
            ->assertJsonMissingPath('data.services')
            ->assertDontSee('password')
            ->assertDontSee('Omura');

        Driver::factory()->for(User::factory()->driver()->inactive(), 'user')->create(['default_vehicle_id' => null]);
        Passenger::factory()->create(['default_driver_id' => null]);
        Vehicle::factory()->create();
        Location::factory()->create(['type' => 'AST']);

        $this->getJson('/api/v1/admin/overview?role=it&drivers=999')->assertOk()
            ->assertJsonPath('data.drivers', 16)
            ->assertJsonPath('data.active_drivers', 15)
            ->assertJsonPath('data.inactive_drivers', 1)
            ->assertJsonPath('data.users', 9)
            ->assertJsonPath('data.vehicles', 17)
            ->assertJsonPath('data.locations', 8)
            ->assertJsonPath('data.master_summary.drivers_without_vehicle', 1)
            ->assertJsonPath('data.master_summary.users_without_default_driver', 1);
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
            ->assertJsonPath('data.operations.started_today', 2)
            ->assertJsonPath('data.operations.completed_today', 2)
            ->assertJsonPath('data.operations.completed_today_minutes', 720)
            ->assertJsonPath('data.operations.completed_yesterday', 1)
            ->assertJsonPath('data.operations.work_minutes', 790)
            ->assertJsonPath('data.operations.previous_work_minutes', 60)
            ->assertJsonPath('data.operations.distribution.total', 4)
            ->assertJsonPath('data.operations.distribution.manual_completed', 3)
            ->assertJsonPath('data.operations.distribution.open_in_period', 1)
            ->assertJsonCount(4, 'data.operations.recent_sessions')
            ->assertJsonPath('data.operations.days.0', [
                'date' => '2026-11-24', 'started' => 0, 'completed' => 0, 'minutes' => null,
                'ast_completed' => 0, 'mess_completed' => 0, 'manual_completed' => 0,
            ])
            ->assertJsonPath('data.operations.days.5', [
                'date' => '2026-11-29', 'started' => 2, 'completed' => 1, 'minutes' => 70,
                'ast_completed' => 0, 'mess_completed' => 0, 'manual_completed' => 1,
            ])
            ->assertJsonPath('data.operations.days.6', [
                'date' => '2026-11-30', 'started' => 2, 'completed' => 2, 'minutes' => 720,
                'ast_completed' => 0, 'mess_completed' => 0, 'manual_completed' => 2,
            ]);
    }

    public function test_range_filter_switches_date_windows_and_rejects_invalid_range(): void
    {
        $this->travelTo('2026-11-30 12:00:00 Asia/Jakarta');
        $admin = User::factory()->it()->create();

        $this->actingAs($admin)->getJson('/api/v1/admin/overview?range=14d')->assertOk()
            ->assertJsonPath('data.operations.range', '14d')
            ->assertJsonPath('data.operations.period_start', '2026-11-17')
            ->assertJsonPath('data.operations.period_end', '2026-11-30')
            ->assertJsonCount(14, 'data.operations.days');

        $this->getJson('/api/v1/admin/overview?range=30d')->assertOk()
            ->assertJsonPath('data.operations.range', '30d')
            ->assertJsonPath('data.operations.period_start', '2026-11-01')
            ->assertJsonPath('data.operations.period_end', '2026-11-30')
            ->assertJsonCount(30, 'data.operations.days');

        $this->getJson('/api/v1/admin/overview?range=month')->assertOk()
            ->assertJsonPath('data.operations.range', 'month')
            ->assertJsonPath('data.operations.period_start', '2026-11-01')
            ->assertJsonPath('data.operations.period_end', '2026-11-30')
            ->assertJsonCount(30, 'data.operations.days');

        $this->getJson('/api/v1/admin/overview?range=999d')->assertUnprocessable()
            ->assertJsonValidationErrors(['range']);
    }

    public function test_rankings_distribution_and_recent_sessions_reflect_ast_and_mess_activity(): void
    {
        $this->travelTo('2026-11-30 18:00:00 Asia/Jakarta');
        $admin = User::factory()->it()->create();
        $security = User::factory()->create(['role' => 'security']);
        $astLoc = Location::factory()->create(['type' => 'AST', 'name' => 'PT AST Cikarang']);
        $messLoc = Location::factory()->create(['type' => 'MESS', 'name' => 'Mess Delta']);
        $vehicle = Vehicle::factory()->create(['plate_number' => 'B 1234 AST', 'brand' => 'Toyota', 'model' => 'Innova']);

        $driverA = Driver::factory()->create(['default_vehicle_id' => $vehicle->id]);
        $driverB = Driver::factory()->create(['default_vehicle_id' => $vehicle->id]);
        $passenger = Passenger::factory()->create(['default_driver_id' => $driverB->id]);

        $astSession = WorkSession::factory()->create([
            'driver_id' => $driverA->id,
            'service_date' => '2026-11-30',
            'recognized_start_at' => '2026-11-30 01:00:00',
            'recognized_end_at' => '2026-11-30 09:00:00',
            'recognized_duration_minutes' => 480,
        ]);
        $astAssignmentId = DB::table('return_assignments')->insertGetId([
            'work_session_id' => $astSession->id,
            'destination_type' => 'AST',
            'passenger_id' => null,
            'vehicle_id' => $vehicle->id,
            'selected_by_user_id' => $driverA->user_id,
            'idempotency_key' => Str::uuid()->toString(),
            'selected_at' => '2026-11-30 08:30:00',
            'superseded_at' => null,
            'selection_snapshot' => json_encode(['plate_number' => 'B 1234 AST', 'model' => 'Toyota Innova'], JSON_THROW_ON_ERROR),
        ]);
        DB::table('attendance_events')->insert([
            [
                'work_session_id' => $astSession->id,
                'return_assignment_id' => null,
                'recorded_by_user_id' => $driverA->user_id,
                'actor_role' => 'driver',
                'event_type' => 'clock_in',
                'location_source' => 'gps',
                'location_id' => $astLoc->id,
                'location_name' => $astLoc->name,
                'location_type' => 'AST',
                'latitude' => -6.2,
                'longitude' => 107.1,
                'accuracy_meters' => 10,
                'distance_meters' => 5,
                'radius_meters_snapshot' => 100,
                'location_captured_at' => '2026-11-30 01:00:00',
                'recorded_at' => '2026-11-30 01:00:00',
                'received_at' => '2026-11-30 01:05:00',
                'idempotency_key' => Str::uuid()->toString(),
                'sync_event_id' => null,
                'recorded_offline' => false,
                'created_at' => '2026-11-30 01:05:00',
            ],
            [
                'work_session_id' => $astSession->id,
                'return_assignment_id' => $astAssignmentId,
                'recorded_by_user_id' => $security->id,
                'actor_role' => 'security',
                'event_type' => 'clock_out',
                'location_source' => 'master',
                'location_id' => $astLoc->id,
                'location_name' => $astLoc->name,
                'location_type' => 'AST',
                'latitude' => -6.2,
                'longitude' => 107.1,
                'accuracy_meters' => null,
                'distance_meters' => null,
                'radius_meters_snapshot' => null,
                'location_captured_at' => null,
                'recorded_at' => '2026-11-30 09:00:00',
                'received_at' => '2026-11-30 09:00:00',
                'idempotency_key' => Str::uuid()->toString(),
                'sync_event_id' => null,
                'recorded_offline' => false,
                'created_at' => '2026-11-30 09:00:00',
            ],
        ]);

        $messSession = WorkSession::factory()->create([
            'driver_id' => $driverB->id,
            'service_date' => '2026-11-30',
            'recognized_start_at' => '2026-11-30 02:00:00',
            'recognized_end_at' => '2026-11-30 08:00:00',
            'recognized_duration_minutes' => 360,
        ]);
        $messAssignmentId = DB::table('return_assignments')->insertGetId([
            'work_session_id' => $messSession->id,
            'destination_type' => 'MESS',
            'passenger_id' => $passenger->id,
            'vehicle_id' => $vehicle->id,
            'selected_by_user_id' => $driverB->user_id,
            'idempotency_key' => Str::uuid()->toString(),
            'selected_at' => '2026-11-30 07:30:00',
            'superseded_at' => null,
            'selection_snapshot' => json_encode([
                'plate_number' => 'B 1234 AST',
                'model' => 'Toyota Innova',
                'user_name' => $passenger->user->name,
            ], JSON_THROW_ON_ERROR),
        ]);
        DB::table('attendance_events')->insert([
            'work_session_id' => $messSession->id,
            'return_assignment_id' => $messAssignmentId,
            'recorded_by_user_id' => $passenger->user_id,
            'actor_role' => 'user',
            'event_type' => 'clock_out',
            'location_source' => 'gps',
            'location_id' => $messLoc->id,
            'location_name' => $messLoc->name,
            'location_type' => 'MESS',
            'latitude' => -6.3,
            'longitude' => 107.2,
            'accuracy_meters' => 12,
            'distance_meters' => 8,
            'radius_meters_snapshot' => 150,
            'location_captured_at' => '2026-11-30 08:00:00',
            'recorded_at' => '2026-11-30 08:00:00',
            'received_at' => '2026-11-30 08:00:00',
            'idempotency_key' => Str::uuid()->toString(),
            'sync_event_id' => null,
            'recorded_offline' => false,
            'created_at' => '2026-11-30 08:00:00',
        ]);

        $this->actingAs($admin)->getJson('/api/v1/admin/overview')->assertOk()
            ->assertJsonPath('data.operations.distribution', [
                'total' => 2,
                'ast_completed' => 1,
                'mess_completed' => 1,
                'manual_completed' => 0,
                'open_in_period' => 0,
            ])
            ->assertJsonPath('data.operations.work_minutes', 840)
            ->assertJsonPath('data.operations.avg_duration_minutes', 420)
            ->assertJsonCount(2, 'data.operations.top_drivers')
            ->assertJsonPath('data.operations.top_drivers.0.driver_id', (string) $driverA->id)
            ->assertJsonPath('data.operations.top_drivers.0.total_minutes', 480)
            ->assertJsonCount(2, 'data.operations.top_locations')
            ->assertJsonPath('data.operations.top_locations.0.name', 'PT AST Cikarang')
            ->assertJsonPath('data.operations.top_locations.0.events_count', 2)
            ->assertJsonCount(2, 'data.operations.routes.completed')
            ->assertJsonCount(2, 'data.operations.recent_sessions');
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
                'total' => 4,
                'working' => 2,
                'waiting_user' => 1,
                'waiting_security' => 1,
                'previous_days' => 4,
            ])
            ->assertJsonPath('data.operations.days.5.started', 3)
            ->assertJsonCount(4, 'data.operations.active_sessions')
            ->assertJsonCount(2, 'data.operations.routes.active')
            ->assertJsonMissingPath('data.operations.open_sessions.driver');
    }

    public function test_ga_with_only_dashboard_permission_has_no_attendance_data_or_links(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->ga()->create());
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'dashboard.view']);

        $this->getJson('/api/v1/admin/overview')->assertOk()
            ->assertJsonPath('data.operations', null)
            ->assertJsonPath('data.master_summary.admin_accounts', 1);

        $this->get('/admin/ga')->assertOk()
            ->assertSee('id="admin-summary"', false)
            ->assertSee('data-master-kpi="active_drivers"', false)
            ->assertDontSee('data-summary-operations', false)
            ->assertDontSee('attendanceDailyBarChart')
            ->assertDontSee('returnDestinationChart')
            ->assertDontSee('dt-route-vehicles')
            ->assertDontSee('Semua absensi');
    }
}
