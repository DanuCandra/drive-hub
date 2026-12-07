<?php

namespace Tests\Feature;

use App\Http\Resources\Api\V1\PassengerMasterResource;
use App\Models\Driver;
use App\Models\Passenger;
use App\Models\User;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PassengerMasterTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    private function values(array $extra = []): array
    {
        return array_replace(['default_driver_id' => null], $extra);
    }

    public function test_authentication_and_role_boundaries(): void
    {
        $this->getJson('/api/v1/master/passengers')->assertUnauthorized();
        foreach (['ga', 'driver', 'user', 'security'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->getJson('/api/v1/master/passengers')->assertForbidden();
            $this->postJson('/api/v1/master/passengers', [])->assertForbidden();
            $this->getJson('/api/v1/master/passengers/options/drivers')->assertForbidden();
        }
    }

    public function test_it_can_manage_user_and_driver_relationship_is_derived(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $user = User::factory()->passenger()->create();
        $driver = Driver::factory()->create();
        $created = $this->postJson('/api/v1/master/passengers', $this->values([
            'user_id' => $user->id, 'default_driver_id' => $driver->id,
        ]))->assertCreated()->assertJsonMissingPath('data.default_return_destination')->assertJsonMissingPath('data.mess_location')->assertJsonMissingPath('data.pickup_time');
        $id = $created->json('data.id');
        $this->getJson('/api/v1/master/drivers/'.$driver->id)->assertOk()->assertJsonPath('data.default_users.0.id', $id);
        $replacement = Driver::factory()->create();
        $updated = $this->putJson('/api/v1/master/passengers/'.$id, $this->values([
            'revision' => $created->json('data.revision'), 'default_driver_id' => $replacement->id,
        ]))->assertOk()->assertJsonPath('data.default_driver_id', (string) $replacement->id);
        $this->getJson('/api/v1/master/drivers/'.$replacement->id)->assertOk()->assertJsonPath('data.default_users.0.id', $id);
        $this->getJson('/api/v1/master/drivers/'.$driver->id)->assertJsonCount(0, 'data.default_users');
        $this->deleteJson('/api/v1/master/passengers/'.$id, ['revision' => $updated->json('data.revision')])->assertNoContent();
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'master.passengers.deleted']);
    }

    public function test_invalid_assignments_and_obsolete_fields_are_rejected(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $account = User::factory()->passenger()->create();
        $this->postJson('/api/v1/master/passengers', $this->values(['user_id' => $account->id, 'default_return_destination' => 'MESS', 'default_vehicle_origin' => 'AST']))->assertUnprocessable()->assertJsonValidationErrors(['default_return_destination', 'default_vehicle_origin']);
        $this->postJson('/api/v1/master/passengers', $this->values(['user_id' => $account->id, 'mess_location_id' => 1]))->assertUnprocessable()->assertJsonValidationErrors('mess_location_id');
        $this->postJson('/api/v1/master/passengers', $this->values(['user_id' => $account->id, 'is_active' => true, 'default_origin_type' => 'AST', 'return_minutes' => 30]))->assertUnprocessable()->assertJsonValidationErrors(['is_active', 'default_origin_type', 'return_minutes']);
        $this->postJson('/api/v1/master/passengers', $this->values(['user_id' => User::factory()->driver()->create()->id]))->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->postJson('/api/v1/master/passengers', $this->values(['user_id' => $account->id, 'default_driver_id' => 999999, 'pickup_time' => '25:00']))->assertUnprocessable()->assertJsonValidationErrors(['default_driver_id', 'pickup_time']);
    }

    public function test_options_search_and_duplicate_accounts(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $passenger = Passenger::factory()->create();
        $available = User::factory()->passenger()->create(['name' => 'Available User']);
        $driver = Driver::factory()->create();
        $this->getJson('/api/v1/master/passengers/options/mess')->assertNotFound();
        $this->getJson('/api/v1/master/passengers/options/accounts?q=Available')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', (string) $available->id)->assertJsonPath('data.0.text', $available->name.' - '.$available->nik);
        $this->getJson('/api/v1/master/passengers/options/drivers')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.text', $driver->user->name.' - '.$driver->user->nik);
        $this->postJson('/api/v1/master/passengers', $this->values(['user_id' => $passenger->user_id]))->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->getJson('/api/v1/master/passengers?q='.urlencode($passenger->user->name))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/master/passengers?q=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/master/passengers/'.$passenger->id.'/standards')->assertNotFound();
    }

    public function test_stale_edits_immutable_identity_and_history_protection(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $p = Passenger::factory()->create();
        $revision = PassengerMasterResource::revision($p);
        $p->update(['default_driver_id' => Driver::factory()->create()->id]);
        $this->putJson('/api/v1/master/passengers/'.$p->id, $this->values(['revision' => $revision]))->assertConflict();
        $this->deleteJson('/api/v1/master/passengers/'.$p->id, ['revision' => $revision])->assertConflict();
        $this->putJson('/api/v1/master/passengers/'.$p->id, $this->values(['revision' => PassengerMasterResource::revision($p), 'user_id' => $p->user_id]))->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->seed(ScenarioSeeder::class);
        $id = DB::table('return_assignments')->whereNotNull('passenger_id')->value('passenger_id');
        $historic = Passenger::findOrFail($id);
        $this->deleteJson('/api/v1/master/passengers/'.$id, ['revision' => PassengerMasterResource::revision($historic)])->assertConflict();
    }

    public function test_ga_permissions_and_revocation(): void
    {
        foreach (['view', 'create'] as $a) {
            DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'master.passengers.'.$a]);
        }
        $this->actingAs(User::factory()->ga()->create());
        $this->get('/admin/ga/users')->assertOk()->assertSee('data-can-edit="false"', false)->assertDontSee('name="mess_location_id"', false);
        $user = User::factory()->passenger()->create();
        $created = $this->postJson('/api/v1/master/passengers', $this->values(['user_id' => $user->id]))->assertCreated();
        $id = $created->json('data.id');
        $this->putJson('/api/v1/master/passengers/'.$id, $this->values(['revision' => $created->json('data.revision')]))->assertForbidden();
        $this->deleteJson('/api/v1/master/passengers/'.$id, [])->assertForbidden();
        foreach (['edit', 'delete'] as $ability) {
            DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'master.passengers.'.$ability]);
        }
        DB::table('role_permissions')->where('role', 'ga')->where('ability', 'master.passengers.create')->delete();
        $this->getJson('/api/v1/master/passengers/options/accounts')->assertForbidden();
        $this->getJson('/api/v1/master/passengers/options/drivers')->assertOk();
        $updated = $this->putJson('/api/v1/master/passengers/'.$id, $this->values(['revision' => $created->json('data.revision')]))->assertOk();
        $this->deleteJson('/api/v1/master/passengers/'.$id, ['revision' => $updated->json('data.revision')])->assertNoContent();
        $this->assertDatabaseHas('audit_logs', ['action' => 'master.passengers.deleted', 'actor_role' => 'ga']);
        DB::table('role_permissions')->where('role', 'ga')->delete();
        $this->get('/admin/ga/users')->assertNotFound();
        $this->getJson('/api/v1/master/passengers')->assertForbidden();
    }
}
