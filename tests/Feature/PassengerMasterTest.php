<?php

namespace Tests\Feature;

use App\Http\Resources\Api\V1\PassengerMasterResource;
use App\Models\Driver;
use App\Models\Location;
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
        return array_replace(['default_driver_id' => null, 'default_origin_type' => 'AST', 'mess_location_id' => null, 'pickup_time' => null], $extra);
    }

    public function test_authentication_and_role_boundaries(): void
    {
        $this->getJson('/api/v1/master/passengers')->assertUnauthorized();
        foreach (['ga', 'driver', 'user'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->getJson('/api/v1/master/passengers')->assertForbidden();
            $this->postJson('/api/v1/master/passengers', [])->assertForbidden();
            $this->getJson('/api/v1/master/passengers/options/mess')->assertForbidden();
        }
    }

    public function test_it_can_manage_user_and_driver_relationship_is_derived(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $user = User::factory()->passenger()->create();
        $driver = Driver::factory()->create();
        $mess = Location::factory()->mess()->create();
        $created = $this->postJson('/api/v1/master/passengers', $this->values(['user_id' => $user->id, 'default_driver_id' => $driver->id, 'default_origin_type' => 'MESS', 'mess_location_id' => $mess->id, 'pickup_time' => '06:00']))->assertCreated()->assertJsonPath('data.pickup_time', '06:00');
        $id = $created->json('data.id');
        $this->getJson('/api/v1/master/drivers/'.$driver->id)->assertOk()->assertJsonPath('data.default_users.0.id', $id);
        $updated = $this->putJson('/api/v1/master/passengers/'.$id, $this->values(['revision' => $created->json('data.revision')]))->assertOk()->assertJsonPath('data.mess_location_id', null)->assertJsonPath('data.default_driver_id', null);
        $this->getJson('/api/v1/master/drivers/'.$driver->id)->assertJsonCount(0, 'data.default_users');
        $this->deleteJson('/api/v1/master/passengers/'.$id, ['revision' => $updated->json('data.revision')])->assertNoContent();
        $this->assertDatabaseHas('users', ['id' => $user->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'master.passengers.deleted']);
    }

    public function test_invalid_assignments_and_obsolete_fields_are_rejected(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $account = User::factory()->passenger()->create();
        $ast = Location::factory()->create();
        $this->postJson('/api/v1/master/passengers', $this->values(['user_id' => $account->id, 'default_origin_type' => 'MESS']))->assertUnprocessable()->assertJsonValidationErrors('mess_location_id');
        $this->postJson('/api/v1/master/passengers', $this->values(['user_id' => $account->id, 'default_origin_type' => 'MESS', 'mess_location_id' => $ast->id]))->assertUnprocessable()->assertJsonValidationErrors('mess_location_id');
        $this->postJson('/api/v1/master/passengers', $this->values(['user_id' => $account->id, 'mess_location_id' => Location::factory()->mess()->create()->id, 'is_active' => true]))->assertUnprocessable()->assertJsonValidationErrors(['mess_location_id', 'is_active']);
        $this->postJson('/api/v1/master/passengers', $this->values(['user_id' => User::factory()->driver()->create()->id]))->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->postJson('/api/v1/master/passengers', $this->values(['user_id' => $account->id, 'default_driver_id' => 999999, 'pickup_time' => '25:00']))->assertUnprocessable()->assertJsonValidationErrors(['default_driver_id', 'pickup_time']);
    }

    public function test_options_search_and_duplicate_accounts(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $passenger = Passenger::factory()->create();
        $available = User::factory()->passenger()->create(['name' => 'Available User']);
        $driver = Driver::factory()->create();
        $mess = Location::factory()->mess()->create();
        Location::factory()->create();
        $this->getJson('/api/v1/master/passengers/options/accounts?q=Available')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', (string) $available->id)->assertJsonPath('data.0.text', $available->name.' - '.$available->nik);
        $this->getJson('/api/v1/master/passengers/options/drivers')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.text', $driver->user->name.' - '.$driver->user->nik);
        $this->getJson('/api/v1/master/passengers/options/mess')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', (string) $mess->id);
        $this->postJson('/api/v1/master/passengers', $this->values(['user_id' => $passenger->user_id]))->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->getJson('/api/v1/master/passengers?q='.urlencode($passenger->user->name))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/master/passengers?q=%25')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_stale_edits_immutable_identity_and_history_protection(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $p = Passenger::factory()->create();
        $revision = PassengerMasterResource::revision($p);
        $p->update(['pickup_time' => '07:00:00']);
        $this->putJson('/api/v1/master/passengers/'.$p->id, $this->values(['revision' => $revision]))->assertConflict();
        $this->deleteJson('/api/v1/master/passengers/'.$p->id, ['revision' => $revision])->assertConflict();
        $this->putJson('/api/v1/master/passengers/'.$p->id, $this->values(['revision' => PassengerMasterResource::revision($p), 'user_id' => $p->user_id]))->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->seed(ScenarioSeeder::class);
        $id = DB::table('work_session_services')->value('passenger_id');
        $historic = Passenger::findOrFail($id);
        $this->deleteJson('/api/v1/master/passengers/'.$id, ['revision' => PassengerMasterResource::revision($historic)])->assertConflict();
    }

    public function test_ga_permissions_and_revocation(): void
    {
        foreach (['view', 'create'] as $a) {
            DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'master.passengers.'.$a]);
        }$this->actingAs(User::factory()->ga()->create());
        $this->get('/admin/ga/users')->assertOk()->assertSee('data-can-edit="false"', false);
        $user = User::factory()->passenger()->create();
        $created = $this->postJson('/api/v1/master/passengers', $this->values(['user_id' => $user->id]))->assertCreated();
        $id = $created->json('data.id');
        $this->putJson('/api/v1/master/passengers/'.$id, $this->values(['revision' => $created->json('data.revision')]))->assertForbidden();
        $this->deleteJson('/api/v1/master/passengers/'.$id, [])->assertForbidden();
        foreach (['edit', 'delete'] as $ability) {
            DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'master.passengers.'.$ability]);
        }
        $updated = $this->putJson('/api/v1/master/passengers/'.$id, $this->values(['revision' => $created->json('data.revision')]))->assertOk();
        $this->deleteJson('/api/v1/master/passengers/'.$id, ['revision' => $updated->json('data.revision')])->assertNoContent();
        $this->assertDatabaseHas('audit_logs', ['action' => 'master.passengers.deleted', 'actor_role' => 'ga']);
        DB::table('role_permissions')->where('role', 'ga')->delete();
        $this->get('/admin/ga/users')->assertNotFound();
        $this->getJson('/api/v1/master/passengers')->assertForbidden();
    }
}
