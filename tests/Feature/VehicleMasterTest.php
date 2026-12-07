<?php

namespace Tests\Feature;

use App\Http\Resources\Api\V1\VehicleResource;
use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VehicleMasterTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    private function values(array $changes = []): array
    {
        return array_replace(['plate_number' => 'H 9999 TS', 'brand' => 'Toyota', 'model' => 'Innova Reborn'], $changes);
    }

    private function grant(array $actions): void
    {
        foreach ($actions as $action) {
            DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'master.vehicles.'.$action, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_guests_cannot_read_or_mutate_vehicles(): void
    {
        $this->getJson('/api/v1/master/vehicles')->assertUnauthorized();
        $this->postJson('/api/v1/master/vehicles', $this->values())->assertUnauthorized();
    }

    #[DataProvider('refusedRoles')]
    public function test_vehicle_endpoints_enforce_roles_and_permissions(string $role): void
    {
        $vehicle = Vehicle::factory()->create();
        $this->actingAs(User::factory()->create(['role' => $role]));
        $base = '/api/v1/master/vehicles';
        $this->getJson($base)->assertForbidden();
        $this->getJson($base.'/'.$vehicle->id)->assertForbidden();
        $this->postJson($base, $this->values())->assertForbidden();
        $this->putJson($base.'/'.$vehicle->id, [])->assertForbidden();
        $this->deleteJson($base.'/'.$vehicle->id, [])->assertForbidden();
    }

    public static function refusedRoles(): array
    {
        return [['driver'], ['user'], ['ga'], ['security']];
    }

    public function test_it_can_create_update_and_delete_an_unused_vehicle_with_audit_trail(): void
    {
        $actor = User::factory()->it()->create();
        $this->actingAs($actor);
        $created = $this->postJson('/api/v1/master/vehicles', $this->values(['plate_number' => ' h9999ts ', 'brand' => ' Toyota ', 'model' => ' Innova  Reborn ']))->assertCreated()->assertJsonPath('data.plate_number', 'H 9999 TS')->assertJsonPath('data.model', 'Innova Reborn');
        $id = $created->json('data.id');
        $changed = $this->putJson('/api/v1/master/vehicles/'.$id, $this->values(['brand' => 'Honda', 'model' => 'CR-V', 'revision' => $created->json('data.revision')]))->assertOk()->assertJsonPath('data.brand', 'Honda');
        $this->assertDatabaseHas('vehicles', ['id' => $id, 'brand' => 'Honda', 'model' => 'CR-V']);
        $this->deleteJson('/api/v1/master/vehicles/'.$id, ['revision' => $changed->json('data.revision')])->assertNoContent();
        $this->assertDatabaseMissing('vehicles', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'master.vehicles.deleted', 'actor_user_id' => $actor->id, 'subject_id' => $id]);
    }

    public function test_search_sort_and_pagination_use_real_vehicle_fields_and_literal_search_characters(): void
    {
        $this->actingAs(User::factory()->it()->create());
        Vehicle::factory()->create(['plate_number' => 'B 2000 AA', 'brand' => 'Honda', 'model' => 'CR-V']);
        Vehicle::factory()->create(['plate_number' => 'H 1000 AB', 'model' => 'Innova']);
        Vehicle::factory()->create(['plate_number' => 'H 3000 AB', 'model' => 'Promo 100%']);
        $this->getJson('/api/v1/master/vehicles?q=Toyota&sort=plate_number&direction=desc&per_page=10')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.plate_number', 'H 3000 AB')->assertJsonPath('meta.total', 2)->assertJsonPath('meta.unfiltered_total', 3);
        $this->getJson('/api/v1/master/vehicles?q=100%25')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/master/vehicles?q=h-1000-ab')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.plate_number', 'H 1000 AB');
        $this->getJson('/api/v1/master/vehicles?q=not-found')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/master/vehicles?sort=invalid&direction=invalid&per_page=999')->assertUnprocessable()->assertJsonValidationErrors(['sort', 'direction', 'per_page']);
    }

    public function test_validation_rejects_duplicate_normalized_plates_and_obsolete_fields(): void
    {
        $this->actingAs(User::factory()->it()->create());
        Vehicle::factory()->create(['plate_number' => 'H 9999 TS']);
        $this->postJson('/api/v1/master/vehicles', $this->values(['plate_number' => 'h9999ts', 'is_active' => true]))->assertUnprocessable()->assertJsonValidationErrors(['plate_number', 'is_active']);
        $this->postJson('/api/v1/master/vehicles', $this->values(['plate_number' => 'h-9999-ts']))->assertUnprocessable()->assertJsonValidationErrors('plate_number');
        $this->postJson('/api/v1/master/vehicles', [])->assertUnprocessable()->assertJsonValidationErrors(['plate_number', 'brand', 'model']);
        $this->postJson('/api/v1/master/vehicles', $this->values(['plate_number' => '<invalid>', 'brand' => str_repeat('A', 81), 'model' => str_repeat('B', 101)]))->assertUnprocessable()->assertJsonValidationErrors(['plate_number', 'brand', 'model']);
        $this->assertDatabaseCount('vehicles', 1);
    }

    public function test_stale_updates_and_deletes_preserve_newer_vehicle_data(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $vehicle = Vehicle::factory()->create();
        $revision = VehicleResource::revision($vehicle);
        $vehicle->update(['model' => 'Versi baru']);
        $this->putJson('/api/v1/master/vehicles/'.$vehicle->id, $this->values(['revision' => $revision]))->assertConflict();
        $this->deleteJson('/api/v1/master/vehicles/'.$vehicle->id, ['revision' => $revision])->assertConflict();
        $this->assertSame('Versi baru', $vehicle->fresh()->model);
    }

    public function test_driver_default_vehicle_cannot_be_deleted(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $driver = Driver::factory()->create();
        $vehicle = $driver->defaultVehicle;
        $this->deleteJson('/api/v1/master/vehicles/'.$vehicle->id, ['revision' => VehicleResource::revision($vehicle)])->assertConflict();
        $this->assertDatabaseHas('vehicles', ['id' => $vehicle->id]);
        $this->assertSame($vehicle->id, $driver->fresh()->default_vehicle_id);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_vehicle_referenced_in_history_remains_even_without_default_driver(): void
    {
        $this->seed(ScenarioSeeder::class);
        $actor = User::where('role', 'it')->firstOrFail();
        $this->actingAs($actor);
        $vehicle = Vehicle::findOrFail(DB::table('return_assignments')->value('vehicle_id'));
        Driver::where('default_vehicle_id', $vehicle->id)->update(['default_vehicle_id' => null]);
        $this->deleteJson('/api/v1/master/vehicles/'.$vehicle->id, ['revision' => VehicleResource::revision($vehicle)])->assertConflict();
        $this->assertDatabaseHas('vehicles', ['id' => $vehicle->id]);
    }

    public function test_read_only_ga_sees_vehicle_page_but_cannot_mutate(): void
    {
        $this->grant(['view']);
        $actor = User::factory()->ga()->create();
        $this->actingAs($actor);
        $vehicle = Vehicle::factory()->create();
        $this->get('/admin/ga/vehicles')->assertOk()->assertSee('datatables-vehicles', false)->assertSee('data-can-create="false"', false)->assertSee('data-can-edit="false"', false)->assertSee('data-can-delete="false"', false);
        $this->getJson('/api/v1/master/vehicles/'.$vehicle->id)->assertOk();
        $this->postJson('/api/v1/master/vehicles', $this->values())->assertForbidden();
        $this->deleteJson('/api/v1/master/vehicles/'.$vehicle->id, [])->assertForbidden();
    }

    public function test_ga_crud_permissions_are_separate_and_revoke_immediately(): void
    {
        $this->grant(['view', 'create']);
        $this->actingAs(User::factory()->ga()->create());
        $created = $this->postJson('/api/v1/master/vehicles', $this->values())->assertCreated();
        $id = $created->json('data.id');
        $data = $this->values(['revision' => $created->json('data.revision')]);
        $this->putJson('/api/v1/master/vehicles/'.$id, $data)->assertForbidden();
        $this->deleteJson('/api/v1/master/vehicles/'.$id, ['revision' => $data['revision']])->assertForbidden();
        $this->grant(['edit', 'delete']);
        $updated = $this->putJson('/api/v1/master/vehicles/'.$id, $data)->assertOk();
        $this->deleteJson('/api/v1/master/vehicles/'.$id, ['revision' => $updated->json('data.revision')])->assertNoContent();
        $this->assertDatabaseHas('audit_logs', ['actor_role' => 'ga', 'action' => 'master.vehicles.deleted']);
        DB::table('role_permissions')->where('role', 'ga')->delete();
        $this->get('/admin/ga/vehicles')->assertNotFound();
        $this->getJson('/api/v1/master/vehicles')->assertForbidden();
    }

    public function test_it_page_uses_native_vuexy_and_has_only_the_three_vehicle_fields(): void
    {
        $this->actingAs(User::factory()->it()->create())->get('/admin/it/vehicles')->assertOk()->assertSee('modal-simple', false)->assertSee('datatables-vehicles', false)->assertDontSee('name="is_active"', false)->assertDontSee('name="reason"', false);
    }
}
