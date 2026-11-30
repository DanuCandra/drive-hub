<?php

namespace Tests\Feature;

use App\Http\Resources\Api\V1\PassengerMasterResource;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\ServiceStandard;
use App\Models\User;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PassengerStandardTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    private function url(Passenger $passenger): string
    {
        return '/api/v1/master/passengers/'.$passenger->id.'/standards';
    }

    /** @param array<string> $abilities */
    private function grant(array $abilities): void
    {
        foreach ($abilities as $ability) {
            DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => $ability]);
        }
    }

    /** @return array<string, mixed> */
    private function values(Passenger $passenger, ?int $outbound = 30, ?int $return = 45): array
    {
        return ['revision' => $this->getJson($this->url($passenger))->assertOk()->json('data.revision'), 'outbound_minutes' => $outbound, 'return_minutes' => $return];
    }

    public function test_guests_and_unprivileged_roles_cannot_read_or_write(): void
    {
        $passenger = Passenger::factory()->create();
        $this->getJson($this->url($passenger))->assertUnauthorized();
        foreach (['driver', 'user', 'ga'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->getJson($this->url($passenger))->assertForbidden();
            $this->putJson($this->url($passenger), [])->assertForbidden();
        }
    }

    public function test_ast_has_separate_durations_and_unset_values_are_distinct_from_zero(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $passenger = Passenger::factory()->create();
        $this->getJson($this->url($passenger))->assertOk()->assertJsonPath('data.outbound_minutes', null)->assertJsonPath('data.return_minutes', null)->assertJsonMissingPath('data.locations');
        $this->putJson($this->url($passenger), $this->values($passenger, 0, 45))->assertOk()->assertJsonPath('data.outbound_minutes', 0)->assertJsonPath('data.return_minutes', 45);
        $this->assertDatabaseHas('service_standards', ['passenger_id' => $passenger->id, 'outbound_minutes' => 0, 'return_minutes' => 45]);
        $this->putJson($this->url($passenger), $this->values($passenger, 25, 45))->assertOk();
        $this->putJson($this->url($passenger), $this->values($passenger, null, 45))->assertOk()->assertJsonPath('data.outbound_minutes', null)->assertJsonPath('data.return_minutes', 45);
        $this->putJson($this->url($passenger), $this->values($passenger, null, null))->assertOk();
        $this->assertDatabaseCount('service_standards', 0);
        foreach (['created', 'updated', 'deleted'] as $action) {
            $this->assertDatabaseHas('audit_logs', ['action' => 'master.standards.'.$action]);
        }
    }

    public function test_mess_does_not_accept_ast_travel_standards(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $passenger = Passenger::factory()->mess()->create();
        $this->getJson($this->url($passenger))->assertOk()->assertJsonPath('data.user.origin', 'MESS')->assertJsonPath('data.outbound_minutes', null)->assertJsonPath('data.return_minutes', null);
        $this->putJson($this->url($passenger), $this->values($passenger))->assertUnprocessable()->assertJsonValidationErrors('outbound_minutes');
        $this->assertDatabaseCount('service_standards', 0);
    }

    public function test_validation_rejects_invalid_durations_and_the_obsolete_location_matrix(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $passenger = Passenger::factory()->create();
        $values = $this->values($passenger);
        foreach (['outbound_minutes', 'return_minutes'] as $field) {
            foreach ([-1, 1.5, 2147483648] as $minutes) {
                $this->putJson($this->url($passenger), array_replace($values, [$field => $minutes]))->assertUnprocessable()->assertJsonValidationErrors($field);
            }
        }
        $this->putJson($this->url($passenger), $values + ['return_location_id' => 1])->assertUnprocessable()->assertJsonValidationErrors('return_location_id');
        $this->putJson($this->url($passenger), $values + ['standards' => [['return_location_id' => 1, 'return_minutes' => 20]]])->assertUnprocessable()->assertJsonValidationErrors('standards');
        $this->assertDatabaseCount('service_standards', 0);
    }

    public function test_stale_cross_user_and_changed_origin_revisions_cannot_overwrite_data(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $passenger = Passenger::factory()->create();
        $otherPassenger = Passenger::factory()->create();
        $values = $this->values($passenger);
        $this->putJson($this->url($otherPassenger), $values)->assertConflict();
        ServiceStandard::factory()->create(['passenger_id' => $passenger->id, 'outbound_minutes' => 10]);
        $this->putJson($this->url($passenger), $values)->assertConflict();
        $values = $this->values($passenger);
        $passenger->update(['default_origin_type' => 'MESS', 'mess_location_id' => Location::factory()->mess()->create()->id]);
        $this->putJson($this->url($passenger), $values)->assertConflict();
        $this->assertDatabaseHas('service_standards', ['passenger_id' => $passenger->id, 'outbound_minutes' => 10]);
    }

    public function test_ga_permissions_apply_per_changed_field_and_saves_are_atomic(): void
    {
        $this->grant(['master.passengers.view', 'master.standards.view', 'master.standards.create']);
        $this->actingAs(User::factory()->ga()->create());
        $passenger = Passenger::factory()->create();
        ServiceStandard::factory()->create(['passenger_id' => $passenger->id, 'outbound_minutes' => null, 'return_minutes' => 10]);
        $this->get('/admin/ga/users/'.$passenger->id.'/standards')->assertOk();
        $this->putJson($this->url($passenger), $this->values($passenger, 20, 11))->assertForbidden();
        $this->assertDatabaseHas('service_standards', ['passenger_id' => $passenger->id, 'outbound_minutes' => null, 'return_minutes' => 10]);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->putJson($this->url($passenger), $this->values($passenger, 20, 10))->assertOk();
        $this->grant(['master.standards.edit']);
        $this->putJson($this->url($passenger), $this->values($passenger, 25, 11))->assertOk();
        $this->putJson($this->url($passenger), $this->values($passenger, null, 11))->assertForbidden();
        $this->grant(['master.standards.delete']);
        $this->putJson($this->url($passenger), $this->values($passenger, null, 11))->assertOk();
        DB::table('role_permissions')->where('ability', 'master.standards.view')->delete();
        $this->getJson($this->url($passenger))->assertForbidden();
    }

    public function test_changing_or_removing_standards_preserves_historical_snapshots(): void
    {
        $this->seed(ScenarioSeeder::class);
        $this->actingAs(User::where('role', 'it')->firstOrFail());
        $session = DB::table('work_sessions')->whereNotNull('calculation_snapshot')->get()->first(fn (object $row): bool => isset(json_decode($row->calculation_snapshot, true)['service_standard_id']));
        $snapshot = json_decode($session->calculation_snapshot, true, flags: JSON_THROW_ON_ERROR);
        $standard = ServiceStandard::findOrFail($snapshot['service_standard_id']);
        $passenger = Passenger::findOrFail($standard->passenger_id);
        $this->putJson($this->url($passenger), $this->values($passenger, 25, 50))->assertOk();
        $this->putJson($this->url($passenger), $this->values($passenger, null, null))->assertOk();
        $this->assertEquals($session, DB::table('work_sessions')->where('id', $session->id)->first());
    }

    public function test_changing_ast_user_to_mess_removes_unneeded_standard_with_an_audit(): void
    {
        $this->grant(['master.passengers.view', 'master.passengers.edit', 'master.standards.view']);
        $this->actingAs(User::factory()->ga()->create());
        $passenger = Passenger::factory()->create();
        ServiceStandard::factory()->for($passenger)->create();
        $values = [
            'revision' => PassengerMasterResource::revision($passenger),
            'default_driver_id' => $passenger->default_driver_id,
            'default_origin_type' => 'MESS',
            'mess_location_id' => Location::factory()->mess()->create()->id,
            'pickup_time' => null,
        ];
        $this->putJson('/api/v1/master/passengers/'.$passenger->id, $values)->assertForbidden();
        $this->assertDatabaseHas('service_standards', ['passenger_id' => $passenger->id]);
        $this->assertDatabaseHas('passengers', ['id' => $passenger->id, 'default_origin_type' => 'AST']);
        $this->grant(['master.standards.delete']);
        $this->putJson('/api/v1/master/passengers/'.$passenger->id, $values)->assertOk();
        $this->assertDatabaseMissing('service_standards', ['passenger_id' => $passenger->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'master.standards.deleted']);
    }

    public function test_read_only_ga_and_retired_api_remain_protected(): void
    {
        $this->grant(['master.passengers.view', 'master.standards.view']);
        $this->actingAs(User::factory()->ga()->create());
        $passenger = Passenger::factory()->create();
        $this->getJson($this->url($passenger))->assertOk()->assertJsonPath('data.permissions', ['create' => false, 'edit' => false, 'delete' => false]);
        $this->putJson($this->url($passenger), $this->values($passenger))->assertForbidden();
        $this->get('/admin/it/users/'.$passenger->id.'/standards')->assertForbidden();
        $this->flushSession();
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/master/standards')->assertStatus(410);
        $this->postJson('/api/v1/master/standards', ['passenger_id' => $passenger->id, 'origin_type' => 'AST', 'pickup_time' => '06:00'])->assertStatus(410);
    }

    public function test_migration_archives_the_matrix_preserves_unambiguous_values_and_removes_obsolete_column(): void
    {
        $old = require database_path('migrations/2026_11_26_020538_create_service_standards_table.php');
        $old->down();
        $old->up();
        $ast = Location::factory()->create();
        $secondAst = Location::factory()->create();
        $first = Passenger::factory()->create();
        $ambiguous = Passenger::factory()->create();
        $mess = Passenger::factory()->mess()->create();
        foreach ([[$first, $ast, 0], [$ambiguous, $ast, 30], [$ambiguous, $secondAst, 45], [$mess, $ast, 30]] as [$passenger, $location, $minutes]) {
            DB::table('service_standards')->insert(['passenger_id' => $passenger->id, 'return_location_id' => $location->id, 'return_minutes' => $minutes]);
        }
        $migration = require database_path('migrations/2026_11_27_035142_simplify_user_service_standards.php');
        $migration->up();
        $this->assertFalse(Schema::hasColumn('service_standards', 'return_location_id'));
        $this->assertDatabaseCount('service_standards', 1);
        $this->assertDatabaseHas('service_standards', ['passenger_id' => $first->id, 'outbound_minutes' => null, 'return_minutes' => 0]);
        $this->assertDatabaseCount('audit_logs', 3);
        $archived = json_decode(DB::table('audit_logs')->where('subject_id', $ambiguous->id)->value('before_values'), true, flags: JSON_THROW_ON_ERROR);
        $this->assertCount(2, $archived['location_standards']);
    }
}
