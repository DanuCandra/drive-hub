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
        return ['Driver' => ['driver'], 'User' => ['user'], 'GA without permission' => ['ga']];
    }

    public function test_summary_reports_an_empty_database_without_inventing_operational_activity(): void
    {
        $this->travelTo('2026-11-30 00:05:00 Asia/Jakarta');
        $response = $this->actingAs(User::factory()->it()->create())->getJson('/api/v1/admin/overview')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPaths([
                'data.drivers' => 0, 'data.users' => 0, 'data.vehicles' => 0, 'data.locations' => 0,
                'data.updated_at' => now('UTC')->toIso8601String(),
                'data.operations.working' => 0, 'data.operations.completed_today' => 0,
                'data.operations.attention_total' => 0, 'data.operations.attention_items' => [],
                'data.operations.days.0.date' => '2026-11-24',
                'data.operations.days.6.date' => '2026-11-30',
            ])->assertJsonCount(7, 'data.operations.days');
        $this->assertSame(array_fill(0, 7, null), array_column($response->json('data.operations.days'), 'minutes'));
    }

    public function test_summary_counts_come_from_current_master_records(): void
    {
        $this->seed(DevelopmentSeeder::class);
        $this->actingAs(User::query()->where('nik', 'GA001')->sole())->getJson('/api/v1/admin/overview')
            ->assertOk()->assertJsonPath('data.drivers', 15)->assertJsonPath('data.users', 22)
            ->assertJsonPath('data.vehicles', 16)->assertJsonPath('data.locations', 7)
            ->assertJsonMissingPath('data.services')->assertDontSee('password')->assertDontSee('Omura');
        Driver::factory()->create(['default_vehicle_id' => null]);
        Passenger::factory()->create();
        Vehicle::factory()->create();
        Location::factory()->create();
        $this->getJson('/api/v1/admin/overview?role=it&drivers=999')->assertOk()
            ->assertJsonPath('data.drivers', 16)->assertJsonPath('data.users', 23)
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
            'service_date' => '2026-11-30', 'status' => 'completed',
            'calculated_duration_minutes' => 240, 'recognized_duration_minutes' => 270,
        ]);
        WorkSession::factory()->create(['service_date' => '2026-11-30', 'status' => 'completed', 'recognized_duration_minutes' => 450]);
        WorkSession::factory()->create(['service_date' => '2026-11-29', 'status' => 'open', 'recognized_duration_minutes' => 120]);
        WorkSession::factory()->create(['service_date' => '2026-11-30', 'status' => 'cancelled', 'recognized_duration_minutes' => 90]);
        WorkSession::factory()->create(['service_date' => '2026-11-23', 'status' => 'completed', 'recognized_duration_minutes' => 60]);

        $this->actingAs(User::factory()->it()->create())->getJson('/api/v1/admin/overview')->assertOk()
            ->assertJsonPath('data.operations.completed_today', 2)
            ->assertJsonPath('data.operations.days.0', ['date' => '2026-11-24', 'minutes' => null])
            ->assertJsonPath('data.operations.days.5', ['date' => '2026-11-29', 'minutes' => null])
            ->assertJsonPath('data.operations.days.6', ['date' => '2026-11-30', 'minutes' => 720]);
    }

    public function test_reviewed_return_leaves_the_queue_and_pending_early_attendance_remains(): void
    {
        $this->travelTo('2026-11-30 12:00:00 Asia/Jakarta');
        $this->seed(ScenarioSeeder::class);
        $this->actingAs(User::query()->where('nik', 'IT001')->sole());
        $lateSession = (string) DB::table('work_sessions')->where('driver_id', User::query()->where('nik', 'DRV004')->sole()->driver->id)->sole()->id;
        $detail = $this->getJson('/api/v1/admin/attendance/'.$lateSession)->assertOk();
        $before = $this->getJson('/api/v1/admin/overview')->assertOk()
            ->assertJsonPath('data.operations.working', 1)
            ->assertJsonPath('data.operations.early_pending', 1)
            ->json('data.operations');
        $late = collect($before['attention_items'])->firstWhere('id', $lateSession);
        $this->assertSame('late', $late['return_comparison']['status']);
        $this->assertArrayNotHasKey('latitude', $late['return_comparison']);
        $this->postJson('/api/v1/admin/attendance/'.$lateSession.'/reviews', [
            'action' => 'accepted_as_reasonable',
            'revision' => $detail->json('data.review_actions.revision'),
        ])->assertCreated();

        $after = $this->getJson('/api/v1/admin/overview')->assertOk()
            ->assertJsonPath('data.operations.early_pending', 1)
            ->assertJsonPath('data.operations.return_attention', $before['return_attention'] - 1)
            ->json('data.operations');
        $this->assertNotContains($lateSession, array_column($after['attention_items'], 'id'));
    }

    public function test_ga_with_only_dashboard_permission_has_no_attendance_data_or_links(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->ga()->create());
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'dashboard.view']);

        $this->getJson('/api/v1/admin/overview')->assertOk()->assertJsonPath('data.operations', null);
        $this->get('/admin/ga')->assertOk()
            ->assertDontSee('overview-attention-table')->assertDontSee('overview-work-chart');
    }
}
