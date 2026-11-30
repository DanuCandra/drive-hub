<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\DevelopmentSeeder;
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
        $this->freezeTime();
        $this->actingAs(User::factory()->it()->create())->getJson('/api/v1/admin/overview')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['data' => [
                'drivers' => 0, 'users' => 0, 'vehicles' => 0, 'locations' => 0,
                'updated_at' => now('UTC')->toIso8601String(),
            ]]);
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
}
