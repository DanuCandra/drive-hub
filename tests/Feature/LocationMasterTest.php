<?php

namespace Tests\Feature;

use App\Http\Resources\Api\V1\LocationResource;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocationMasterTest extends TestCase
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
        return array_replace(['code' => 'AST-TEST', 'name' => 'AST Test', 'type' => 'AST', 'latitude' => '-6.9000000', 'longitude' => '110.4000000', 'radius_meters' => 150], $changes);
    }

    private function grant(array $actions): void
    {
        foreach ($actions as $action) {
            DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'master.locations.'.$action, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_guests_cannot_read_or_mutate_locations(): void
    {
        $this->getJson('/api/v1/master/locations')->assertUnauthorized();
        $this->postJson('/api/v1/master/locations', [])->assertUnauthorized();
        $this->get('/admin/it/locations/create')->assertRedirect();
    }

    #[DataProvider('refusedRoles')]
    public function test_location_endpoints_enforce_role_and_permissions(string $role): void
    {
        $location = Location::factory()->create();
        $this->actingAs(User::factory()->create(['role' => $role]));
        $url = '/api/v1/master/locations';
        $this->getJson($url)->assertForbidden();
        $this->getJson($url.'/'.$location->id)->assertForbidden();
        $this->postJson($url, $this->values())->assertForbidden();
        $this->putJson($url.'/'.$location->id, [])->assertForbidden();
        $this->deleteJson($url.'/'.$location->id, [])->assertForbidden();
    }

    public static function refusedRoles(): array
    {
        return [['driver'], ['user'], ['ga'], ['security']];
    }

    public function test_it_can_manage_location_coordinates_radius_and_type_with_audit(): void
    {
        $it = User::factory()->it()->create();
        $this->actingAs($it);
        $created = $this->postJson('/api/v1/master/locations', $this->values(['code' => ' ast-test ', 'name' => ' AST  Test ']))->assertCreated()->assertJsonPath('data.code', 'AST-TEST')->assertJsonPath('data.name', 'AST Test')->assertJsonPath('data.latitude', '-6.9000000');
        $created->assertJsonMissingPath('data.clock_in_time')->assertJsonMissingPath('data.return_late_tolerance_minutes');
        $id = $created->json('data.id');
        $updated = $this->putJson('/api/v1/master/locations/'.$id, $this->values(['type' => 'MESS', 'radius_meters' => 200, 'latitude' => '-6.9111111', 'revision' => $created->json('data.revision')]))->assertOk()->assertJsonPath('data.radius_meters', 200)->assertJsonPath('data.latitude', '-6.9111111');
        $this->assertDatabaseHas('locations', ['id' => $id, 'type' => 'MESS', 'radius_meters' => 200]);
        $this->deleteJson('/api/v1/master/locations/'.$id, ['revision' => $updated->json('data.revision')])->assertNoContent();
        $this->assertDatabaseMissing('locations', ['id' => $id]);
        foreach (['created', 'updated', 'deleted'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['actor_user_id' => $it->id, 'action' => 'master.locations.'.$action, 'subject_id' => $id]);
        }
        $this->assertDatabaseCount('drivers', 0);
    }

    public function test_location_radius_is_independent_and_requires_location_edit_permission(): void
    {
        $location = Location::factory()->create(['radius_meters' => 150]);
        $other = Location::factory()->create(['radius_meters' => 300]);
        $this->actingAs(User::factory()->ga()->create());
        $this->grant(['view']);
        $url = '/api/v1/master/locations/'.$location->id;
        $read = $this->getJson($url)->assertOk()->assertJsonPath('data.radius_meters', 150);
        $change = $this->values(['revision' => $read->json('data.revision'), 'radius_meters' => 200]);
        $this->putJson($url, $change)->assertForbidden();

        $this->grant(['edit']);
        $updated = $this->putJson($url, $change)->assertOk()->assertJsonPath('data.radius_meters', 200);
        $this->putJson($url, array_replace($change, ['radius_meters' => 250]))->assertConflict();
        $this->assertDatabaseHas('locations', ['id' => $other->id, 'radius_meters' => 300]);
        $audit = DB::table('audit_logs')->where('action', 'master.locations.updated')->where('subject_id', $location->id)->first();
        $this->assertSame(200, json_decode($audit->after_values, true, flags: JSON_THROW_ON_ERROR)['radius_meters']);
        $this->putJson($url, array_replace($change, ['revision' => $updated->json('data.revision'), 'radius_meters' => 175]))
            ->assertOk()->assertJsonPath('data.radius_meters', 175);
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_geofence_values_never_persist(array $changes, array $errors): void
    {
        $this->actingAs(User::factory()->it()->create())->postJson('/api/v1/master/locations', $this->values($changes))->assertUnprocessable()->assertJsonValidationErrors($errors);
        $this->assertDatabaseCount('locations', 0);
    }

    public static function invalidValues(): array
    {
        return [
            'latitude' => [['latitude' => 90.1], ['latitude']], 'longitude' => [['longitude' => -180.1], ['longitude']],
            'precision' => [['latitude' => '-6.12345678'], ['latitude']], 'missing pin' => [['latitude' => null, 'longitude' => null], ['latitude', 'longitude']],
            'zero radius' => [['radius_meters' => 0], ['radius_meters']], 'fraction' => [['radius_meters' => 1.5], ['radius_meters']],
            'db limit' => [['radius_meters' => 2147483648], ['radius_meters']],
            'legacy time fields' => [
                ['clock_in_time' => '05:30', 'clock_in_window_minutes' => 15, 'return_late_tolerance_minutes' => 30],
                ['clock_in_time', 'clock_in_window_minutes', 'return_late_tolerance_minutes'],
            ],
            'type' => [['type' => 'OTHER'], ['type']], 'code' => [['code' => 'AST/1'], ['code']],
            'internal fields' => [['is_active' => true, 'reason' => 'note', 'driver_id' => 1, 'timezone' => 'UTC', 'created_by_user_id' => 1], ['is_active', 'reason', 'driver_id', 'timezone', 'created_by_user_id']],
        ];
    }

    public function test_duplicate_codes_and_incomplete_forms_are_rejected(): void
    {
        $this->actingAs(User::factory()->it()->create());
        Location::factory()->create(['code' => 'AST-TEST']);
        $this->postJson('/api/v1/master/locations', $this->values(['code' => 'ast-test']))->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/master/locations', [])->assertUnprocessable()->assertJsonValidationErrors(['code', 'name', 'type', 'latitude', 'longitude', 'radius_meters']);
    }

    public function test_search_type_filter_sort_and_pagination_use_literal_search_characters(): void
    {
        $this->actingAs(User::factory()->it()->create());
        Location::factory()->create(['name' => 'AST Alpha', 'radius_meters' => 150]);
        Location::factory()->mess()->create(['name' => 'MESS 100%', 'radius_meters' => 80]);
        Location::factory()->mess()->create(['name' => 'MESS Beta', 'radius_meters' => 120]);
        $this->getJson('/api/v1/master/locations?type=MESS&sort=radius_meters&direction=asc&per_page=10')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.unfiltered_total', 3)->assertJsonPath('data.0.radius_meters', 80);
        $this->getJson('/api/v1/master/locations?q=100%25')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/master/locations?q=missing')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/master/locations?type=BAD&sort=invalid&per_page=99')->assertUnprocessable()->assertJsonValidationErrors(['type', 'sort', 'per_page']);
    }

    public function test_stale_update_and_delete_preserve_newer_location_settings(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $location = Location::factory()->create();
        $revision = LocationResource::revision($location);
        $location->update(['radius_meters' => 350]);
        $this->putJson('/api/v1/master/locations/'.$location->id, $this->values(['revision' => $revision]))->assertConflict();
        $this->deleteJson('/api/v1/master/locations/'.$location->id, ['revision' => $revision])->assertConflict();
        $this->assertSame(350, $location->fresh()->radius_meters);
    }

    public function test_unused_mess_can_be_converted_without_changing_any_user_profile(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $location = Location::factory()->mess()->create();
        $passenger = Passenger::factory()->create();
        $revision = LocationResource::revision($location);
        $updated = $this->putJson('/api/v1/master/locations/'.$location->id, $this->values(['code' => $location->code, 'revision' => $revision]))
            ->assertOk()->assertJsonPath('data.type', 'AST');
        $this->deleteJson('/api/v1/master/locations/'.$location->id, ['revision' => $updated->json('data.revision')])->assertNoContent();
        $this->assertModelExists($passenger);
    }

    public function test_location_referenced_by_attendance_history_remains_protected(): void
    {
        $this->seed(ScenarioSeeder::class);
        $this->actingAs(User::where('role', 'it')->firstOrFail());
        $location = Location::findOrFail(DB::table('attendance_events')->where('event_type', 'clock_in')->value('location_id'));
        $this->deleteJson('/api/v1/master/locations/'.$location->id, ['revision' => LocationResource::revision($location)])->assertConflict();
        $this->assertDatabaseHas('locations', ['id' => $location->id]);
    }

    public function test_ga_pages_and_api_obey_independent_permissions_and_role_bound_urls(): void
    {
        $this->grant(['view']);
        $ga = User::factory()->ga()->create();
        $location = Location::factory()->create();
        $this->actingAs($ga);
        $this->get('/admin/ga/locations')->assertOk()->assertSee('data-can-create="false"', false)->assertSee('data-can-edit="false"', false);
        $this->get('/admin/ga/locations/'.$location->id)->assertOk()->assertSee('data-mode="view"', false)->assertDontSee('id="location-save"', false);
        $this->get('/admin/ga/locations/create')->assertForbidden();
        $this->get('/admin/ga/locations/'.$location->id.'/edit')->assertForbidden();
        $this->get('/admin/it/locations/'.$location->id)->assertForbidden();
        $this->postJson('/api/v1/master/locations', $this->values())->assertForbidden();
        $this->grant(['create']);
        $created = $this->postJson('/api/v1/master/locations', $this->values())->assertCreated();
        $id = $created->json('data.id');
        $values = $this->values(['revision' => $created->json('data.revision')]);
        $this->putJson('/api/v1/master/locations/'.$id, $values)->assertForbidden();
        $this->deleteJson('/api/v1/master/locations/'.$id, ['revision' => $values['revision']])->assertForbidden();
        $this->grant(['edit', 'delete']);
        $this->get('/admin/ga/locations/'.$id.'/edit')->assertOk();
        $this->putJson('/api/v1/master/locations/'.$id, $values)->assertOk();
        $this->deleteJson('/api/v1/master/locations/'.$id, ['revision' => $values['revision']])->assertNoContent();
        $this->assertDatabaseHas('audit_logs', ['action' => 'master.locations.deleted', 'actor_role' => 'ga']);
        DB::table('role_permissions')->where('role', 'ga')->delete();
        $this->get('/admin/ga/locations')->assertNotFound();
        $this->getJson('/api/v1/master/locations')->assertForbidden();
    }

    public function test_it_uses_dedicated_location_forms_and_existing_map_controls(): void
    {
        $this->actingAs(User::factory()->it()->create())->get('/admin/it/locations/create')->assertOk()->assertSee('id="location-map"', false)->assertSee('name="radius_meters"', false)->assertDontSee('name="clock_in_time"', false)->assertDontSee('name="return_late_tolerance_minutes"', false)->assertDontSee('name="driver_id"', false)->assertDontSee('name="is_active"', false);
    }
}
