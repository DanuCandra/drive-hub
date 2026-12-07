<?php

namespace Tests\Feature;

use App\Http\Resources\Api\V1\DriverMasterResource;
use App\Models\Driver;
use App\Models\Passenger;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DriverMasterTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    private function grant(array $actions): void
    {
        foreach ($actions as $action) {
            DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'master.drivers.'.$action, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_guests_cannot_read_options_or_mutate_drivers(): void
    {
        $this->getJson('/api/v1/master/drivers')->assertUnauthorized();
        $this->getJson('/api/v1/master/drivers/options/accounts')->assertUnauthorized();
        $this->postJson('/api/v1/master/drivers', [])->assertUnauthorized();
    }

    #[DataProvider('refusedRoles')]
    public function test_driver_endpoints_enforce_roles_and_permissions(string $role): void
    {
        $driver = Driver::factory()->create();
        $this->actingAs(User::factory()->create(['role' => $role]));
        $base = '/api/v1/master/drivers';
        $this->getJson($base)->assertForbidden();
        $this->getJson($base.'/'.$driver->id)->assertForbidden();
        $this->getJson($base.'/options/accounts')->assertForbidden();
        $this->getJson($base.'/options/vehicles')->assertForbidden();
        $this->postJson($base, [])->assertForbidden();
        $this->putJson($base.'/'.$driver->id, [])->assertForbidden();
        $this->deleteJson($base.'/'.$driver->id, [])->assertForbidden();
    }

    public static function refusedRoles(): array
    {
        return [['driver'], ['user'], ['ga'], ['security']];
    }

    public function test_it_can_manage_default_vehicle_and_delete_unused_profile_without_deleting_account(): void
    {
        $actor = User::factory()->it()->create();
        $account = User::factory()->driver()->create();
        $vehicle = Vehicle::factory()->create();
        $this->actingAs($actor);
        $created = $this->postJson('/api/v1/master/drivers', ['user_id' => $account->id, 'default_vehicle_id' => $vehicle->id, 'default_vehicle_origin' => 'AST'])
            ->assertCreated()->assertJsonPath('data.default_vehicle_id', (string) $vehicle->id)->assertJsonPath('data.default_vehicle_origin', 'AST');
        $id = $created->json('data.id');
        $replacement = Vehicle::factory()->create();
        $replaced = $this->putJson('/api/v1/master/drivers/'.$id, ['default_vehicle_id' => $replacement->id, 'default_vehicle_origin' => 'MESS', 'revision' => $created->json('data.revision')])
            ->assertOk()->assertJsonPath('data.default_vehicle.plate_number', $replacement->plate_number)->assertJsonPath('data.default_vehicle_origin', 'MESS');
        $this->assertDatabaseHas('drivers', ['id' => $id, 'default_vehicle_id' => $replacement->id, 'default_vehicle_origin' => 'MESS']);
        $this->getJson('/api/v1/master/drivers?q=MESS')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->putJson('/api/v1/master/drivers/'.$id, ['default_vehicle_id' => null, 'revision' => $replaced->json('data.revision'), 'default_vehicle_origin' => 'OTHER'])
            ->assertUnprocessable()->assertJsonValidationErrors('default_vehicle_origin');
        $changed = $this->putJson('/api/v1/master/drivers/'.$id, ['default_vehicle_id' => null, 'revision' => $replaced->json('data.revision')])
            ->assertOk()->assertJsonPath('data.default_vehicle', null)->assertJsonPath('data.default_vehicle_origin', 'MESS');
        $this->deleteJson('/api/v1/master/drivers/'.$id, ['revision' => $changed->json('data.revision')])->assertNoContent();
        $this->assertDatabaseMissing('drivers', ['id' => $id]);
        $this->assertDatabaseHas('users', ['id' => $account->id, 'role' => 'driver']);
        foreach (['created', 'updated', 'deleted'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => 'master.drivers.'.$action, 'actor_user_id' => $actor->id, 'subject_id' => $id]);
        }
    }

    public function test_user_assignments_are_derived_and_cannot_be_edited_on_driver(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $driver = Driver::factory()->create();
        $passengers = Passenger::factory()->count(2)->create(['default_driver_id' => $driver->id]);
        $this->getJson('/api/v1/master/drivers/'.$driver->id)->assertOk()->assertJsonCount(2, 'data.default_users')->assertJsonPath('data.default_users.0.id', (string) $passengers[0]->id);
        $values = ['default_vehicle_id' => null, 'revision' => DriverMasterResource::revision($driver)];
        $this->putJson('/api/v1/master/drivers/'.$driver->id, $values + ['default_passenger_id' => $passengers[0]->id, 'is_active' => false])->assertUnprocessable()->assertJsonValidationErrors(['default_passenger_id', 'is_active']);
        $this->putJson('/api/v1/master/drivers/'.$driver->id, $values)->assertOk()->assertJsonCount(2, 'data.default_users');
        $this->assertSame($driver->id, $passengers[0]->fresh()->default_driver_id);
        $this->deleteJson('/api/v1/master/drivers/'.$driver->id, ['revision' => DriverMasterResource::revision($driver->fresh())])->assertConflict();
    }

    public function test_searchable_options_only_offer_unconfigured_driver_accounts(): void
    {
        $this->actingAs(User::factory()->it()->create());
        Driver::factory()->create();
        $available = User::factory()->driver()->create(['name' => 'Rudi Tersedia', 'nik' => 'AVAILABLE01']);
        User::factory()->passenger()->create(['name' => 'Rudi User']);
        Vehicle::factory()->create(['plate_number' => 'H 1234 XX', 'brand' => 'Toyota', 'model' => 'Innova']);
        $this->getJson('/api/v1/master/drivers/options/accounts?q=Rudi')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', (string) $available->id)->assertJsonPath('meta.has_more', false);
        $this->getJson('/api/v1/master/drivers/options/vehicles?q=1234')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/master/drivers/options/vehicles?q=h1234xx')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/master/drivers/options/vehicles?q=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/master/drivers/options/accounts?q=missing')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_driver_search_includes_nik_vehicle_and_assigned_user_without_exposing_account_secrets(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $driver = Driver::factory()->create(['user_id' => User::factory()->driver()->create(['nik' => 'UNIK123', 'name' => 'Budi Driver']), 'default_vehicle_id' => Vehicle::factory()->create(['plate_number' => 'H 4321 ZZ'])]);
        Passenger::factory()->create(['default_driver_id' => $driver->id, 'user_id' => User::factory()->passenger()->create(['name' => 'Omura User'])]);
        Driver::factory()->create();
        foreach (['UNIK123', '4321', 'H4321ZZ', 'Omura'] as $term) {
            $response = $this->getJson('/api/v1/master/drivers?q='.$term.'&sort=plate_number&direction=desc&per_page=10')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', (string) $driver->id)->assertJsonPath('meta.unfiltered_total', 2);
            $this->assertArrayNotHasKey('password', $response->json('data.0'));
            $this->assertArrayNotHasKey('email', $response->json('data.0'));
        }
        $this->getJson('/api/v1/master/drivers?sort=invalid&per_page=999')->assertUnprocessable()->assertJsonValidationErrors(['sort', 'per_page']);
    }

    public function test_profile_validation_rejects_duplicates_wrong_roles_missing_vehicles_and_identity_changes(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $driver = Driver::factory()->create();
        $base = '/api/v1/master/drivers';
        $this->postJson($base, ['user_id' => $driver->user_id, 'default_vehicle_id' => null])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->postJson($base, ['user_id' => User::factory()->passenger()->create()->id, 'default_vehicle_id' => null])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->postJson($base, ['user_id' => User::factory()->driver()->create()->id, 'default_vehicle_id' => 999999])->assertUnprocessable()->assertJsonValidationErrors('default_vehicle_id');
        $this->putJson($base.'/'.$driver->id, ['user_id' => $driver->user_id, 'default_vehicle_id' => null, 'revision' => DriverMasterResource::revision($driver)])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->assertDatabaseCount('drivers', 1);
    }

    public function test_stale_update_and_delete_cannot_overwrite_newer_assignment(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $driver = Driver::factory()->create();
        $revision = DriverMasterResource::revision($driver);
        $vehicle = Vehicle::factory()->create();
        $driver->update(['default_vehicle_id' => $vehicle->id]);
        $this->putJson('/api/v1/master/drivers/'.$driver->id, ['default_vehicle_id' => null, 'revision' => $revision])->assertConflict();
        $this->deleteJson('/api/v1/master/drivers/'.$driver->id, ['revision' => $revision])->assertConflict();
        $this->assertSame($vehicle->id, $driver->fresh()->default_vehicle_id);
    }

    public function test_historic_driver_cannot_be_deleted_even_after_user_defaults_are_cleared(): void
    {
        $this->seed(ScenarioSeeder::class);
        $this->actingAs(User::where('role', 'it')->firstOrFail());
        $driver = Driver::findOrFail(DB::table('work_sessions')->value('driver_id'));
        Passenger::where('default_driver_id', $driver->id)->update(['default_driver_id' => null]);
        $this->deleteJson('/api/v1/master/drivers/'.$driver->id, ['revision' => DriverMasterResource::revision($driver)])->assertConflict();
        $this->assertDatabaseHas('drivers', ['id' => $driver->id]);
    }

    public function test_read_only_ga_can_view_but_cannot_load_edit_options_or_mutate(): void
    {
        $this->grant(['view']);
        $this->actingAs(User::factory()->ga()->create());
        $driver = Driver::factory()->create();
        $this->get('/admin/ga/drivers')->assertOk()->assertSee('datatables-drivers', false)->assertSee('data-can-create="false"', false)->assertSee('data-can-edit="false"', false)->assertSee('data-can-delete="false"', false);
        $this->getJson('/api/v1/master/drivers/'.$driver->id)->assertOk();
        $this->getJson('/api/v1/master/drivers/options/vehicles')->assertForbidden();
        $this->putJson('/api/v1/master/drivers/'.$driver->id, [])->assertForbidden();
    }

    public function test_ga_create_edit_delete_permissions_are_independent_and_revoke_immediately(): void
    {
        $this->grant(['view', 'create']);
        $this->actingAs(User::factory()->ga()->create());
        $account = User::factory()->driver()->create();
        $created = $this->postJson('/api/v1/master/drivers', ['user_id' => $account->id, 'default_vehicle_id' => null])->assertCreated();
        $base = '/api/v1/master/drivers/'.$created->json('data.id');
        $values = ['default_vehicle_id' => Vehicle::factory()->create()->id, 'revision' => $created->json('data.revision')];
        $this->putJson($base, $values)->assertForbidden();
        $this->deleteJson($base, ['revision' => $values['revision']])->assertForbidden();
        $this->grant(['edit', 'delete']);
        DB::table('role_permissions')->where('role', 'ga')->where('ability', 'master.drivers.create')->delete();
        $this->getJson('/api/v1/master/drivers/options/accounts')->assertForbidden();
        $this->getJson('/api/v1/master/drivers/options/vehicles')->assertOk();
        $changed = $this->putJson($base, $values)->assertOk();
        $this->deleteJson($base, ['revision' => $changed->json('data.revision')])->assertNoContent();
        $this->assertDatabaseHas('audit_logs', ['action' => 'master.drivers.deleted', 'actor_role' => 'ga']);
        DB::table('role_permissions')->where('role', 'ga')->delete();
        $this->get('/admin/ga/drivers')->assertNotFound();
        $this->getJson('/api/v1/master/drivers')->assertForbidden();
    }
}
