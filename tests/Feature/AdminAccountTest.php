<?php

namespace Tests\Feature;

use App\Http\Resources\Api\V1\AdminAccountResource;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Passenger;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAccountTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    private function values(array $overrides = []): array
    {
        return array_replace(['nik' => '000078', 'name' => 'Pengguna Baru', 'role' => 'user', 'is_active' => true, 'password' => 'Initial123!'], $overrides);
    }

    public function test_guests_cannot_access_accounts(): void
    {
        $this->getJson('/api/v1/master/accounts')->assertUnauthorized();
    }

    #[DataProvider('otherRoles')]
    public function test_only_it_can_use_every_account_endpoint(string $role): void
    {
        $target = User::factory()->driver()->create();
        $this->actingAs(User::factory()->create(['role' => $role]));
        $this->getJson('/api/v1/master/accounts')->assertForbidden();
        $this->getJson('/api/v1/master/accounts/'.$target->id)->assertForbidden();
        $this->postJson('/api/v1/master/accounts', $this->values())->assertForbidden();
        $this->putJson('/api/v1/master/accounts/'.$target->id, $this->values())->assertForbidden();
        $this->deleteJson('/api/v1/master/accounts/'.$target->id)->assertForbidden();
    }

    public static function otherRoles(): array
    {
        return [['ga'], ['driver'], ['user'], ['security']];
    }

    public function test_it_can_manage_the_shared_security_account_without_creating_a_second_one(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $account = User::factory()->security()->create();

        $this->getJson('/api/v1/master/accounts?role=security')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/master/accounts', $this->values(['role' => 'security']))
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->putJson('/api/v1/master/accounts/'.$account->id, $this->values([
            'nik' => $account->nik, 'role' => 'security', 'is_active' => false,
            'revision' => AdminAccountResource::revision($account),
        ]))->assertOk()->assertJsonPath('data.is_active', false);
    }

    public function test_it_can_create_edit_filter_and_delete_an_unused_account_without_exposing_secrets(): void
    {
        $it = User::factory()->it()->create();
        $this->actingAs($it);
        $created = $this->postJson('/api/v1/master/accounts', $this->values())->assertCreated()->assertJsonPath('data.nik', '000078')->assertJsonMissingPath('data.password');
        $id = $created->json('data.id');
        $account = User::findOrFail($id);
        $this->assertTrue(Hash::check('Initial123!', $account->password));
        $updated = $this->putJson('/api/v1/master/accounts/'.$id, $this->values(['name' => 'Revisi', 'role' => 'ga', 'is_active' => false, 'password' => null, 'revision' => $created->json('data.revision')]))->assertOk()->assertJsonPath('data.role', 'ga')->assertJsonPath('data.is_active', false);
        $this->assertTrue(Hash::check('Initial123!', $account->fresh()->password));
        $this->getJson('/api/v1/master/accounts?q=Revisi&role=ga&active=0')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('meta.total', 1);
        $this->deleteJson('/api/v1/master/accounts/'.$id, ['revision' => $updated->json('data.revision')])->assertNoContent();
        $this->assertDatabaseMissing('users', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'master.accounts.deleted', 'subject_id' => $id]);
        $this->assertStringNotContainsString('Initial123!', json_encode(AuditLog::all()));
    }

    public function test_stale_updates_and_deletes_do_not_overwrite_newer_data_including_password_changes(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $account = User::factory()->driver()->create();
        $revision = AdminAccountResource::revision($account);
        $account->forceFill(['password' => 'changed-elsewhere'])->save();
        $this->putJson('/api/v1/master/accounts/'.$account->id, $this->values(['revision' => $revision]))->assertConflict();
        $this->deleteJson('/api/v1/master/accounts/'.$account->id, ['revision' => $revision])->assertConflict();
        $this->assertTrue(Hash::check('changed-elsewhere', $account->fresh()->password));
    }

    public function test_it_can_reset_password_and_the_old_password_stops_working(): void
    {
        $it = User::factory()->it()->create();
        $account = User::factory()->ga()->create();
        $this->actingAs($it)->putJson('/api/v1/master/accounts/'.$account->id, $this->values(['nik' => $account->nik, 'role' => 'ga', 'password' => 'NewPassword99', 'revision' => AdminAccountResource::revision($account)]))->assertOk();
        $this->assertTrue(Hash::check('NewPassword99', $account->fresh()->password));
        $this->assertFalse(Hash::check('password', $account->fresh()->password));
        $this->assertTrue(AuditLog::where('action', 'master.accounts.updated')->sole()->after_values['password_changed']);
        $this->assertStringNotContainsString('NewPassword99', json_encode(AuditLog::all()));
    }

    public function test_admin_account_password_is_always_hashed_from_the_submitted_text(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $password = Hash::make('ExamplePassword');

        $response = $this->postJson('/api/v1/master/accounts', $this->values(['password' => $password]))->assertCreated();
        $account = User::findOrFail($response->json('data.id'));

        $this->assertTrue(Hash::check($password, $account->password));
    }

    public function test_deactivating_an_account_stops_existing_sessions_and_new_sign_ins(): void
    {
        $it = User::factory()->it()->create();
        $driver = User::factory()->driver()->create();
        $guard = Auth::guard('web');
        $session = [
            $guard->getName() => $driver->id,
            'password_hash_web' => $guard->hashPasswordForCookie($driver->password),
            'drivehub.auth_role' => 'driver',
        ];

        $this->actingAs($it)->putJson('/api/v1/master/accounts/'.$driver->id, $this->values([
            'nik' => $driver->nik, 'name' => $driver->name, 'role' => 'driver',
            'is_active' => false, 'password' => null, 'revision' => AdminAccountResource::revision($driver),
        ]))->assertOk();

        Auth::forgetGuards();
        $this->withSession($session)->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->postJson('/api/v1/auth/login', ['nik' => $driver->nik, 'password' => 'password'])
            ->assertUnprocessable()->assertJsonValidationErrors('nik');
    }

    public function test_self_deactivation_role_change_and_deletion_are_rejected(): void
    {
        $it = User::factory()->it()->create();
        $this->actingAs($it);
        $this->getJson('/api/v1/master/accounts/'.$it->id)->assertOk()->assertJsonPath('data.is_current_account', true);
        $revision = AdminAccountResource::revision($it);
        $this->putJson('/api/v1/master/accounts/'.$it->id, $this->values(['revision' => $revision, 'is_active' => false]))->assertUnprocessable();
        $this->putJson('/api/v1/master/accounts/'.$it->id, $this->values(['revision' => $revision, 'role' => 'ga']))->assertUnprocessable();
        $this->deleteJson('/api/v1/master/accounts/'.$it->id, ['revision' => $revision])->assertUnprocessable();
        $this->assertTrue($it->fresh()->is_active);
    }

    public function test_role_changes_and_deletion_preserve_accounts_referenced_by_operational_data(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $driver = Driver::factory()->create();
        Passenger::factory()->for($driver, 'defaultDriver')->create();
        $account = $driver->user;
        $revision = AdminAccountResource::revision($account);
        $this->putJson('/api/v1/master/accounts/'.$account->id, $this->values(['nik' => $account->nik, 'revision' => $revision, 'role' => 'ga']))->assertConflict();
        $this->deleteJson('/api/v1/master/accounts/'.$account->id, ['revision' => $revision])->assertConflict();
        $this->assertSame('driver', $account->fresh()->role);
        $this->assertDatabaseHas('drivers', ['id' => $driver->id]);
    }

    public function test_invalid_fields_duplicate_nik_and_short_passwords_are_rejected(): void
    {
        $it = User::factory()->it()->create();
        $this->actingAs($it);
        $this->postJson('/api/v1/master/accounts', [])->assertUnprocessable()->assertJsonValidationErrors(['nik', 'name', 'role', 'password', 'is_active']);
        $this->postJson('/api/v1/master/accounts', $this->values(['nik' => $it->nik, 'password' => '123', 'role' => 'unknown', 'email' => 'test@example.com']))->assertUnprocessable()->assertJsonValidationErrors(['nik', 'password', 'role', 'email']);
        foreach ([['invalid'], "valid\0text", str_repeat('長', 30)] as $password) {
            $this->postJson('/api/v1/master/accounts', $this->values(['password' => $password]))
                ->assertUnprocessable()->assertJsonValidationErrors('password');
        }
        $this->assertDatabaseCount('users', 1);
    }

    public function test_unreferenced_old_profiles_can_be_removed_when_it_changes_a_role(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $driver = Driver::factory()->create();
        $account = $driver->user;
        $this->putJson('/api/v1/master/accounts/'.$account->id, $this->values(['nik' => $account->nik, 'revision' => AdminAccountResource::revision($account), 'role' => 'ga']))->assertOk()->assertJsonPath('data.role', 'ga');
        $this->assertDatabaseMissing('drivers', ['id' => $driver->id]);
    }

    public function test_it_can_open_the_native_accounts_page_but_ga_cannot(): void
    {
        $this->actingAs(User::factory()->it()->create())->get('/admin/it/accounts')->assertOk()->assertSee('account-editor', false)->assertDontSee('id="app"', false);
        $this->withSession(['drivehub.auth_role' => 'ga'])->actingAs(User::factory()->ga()->create())->get('/admin/ga/accounts')->assertNotFound();
    }

    public function test_native_datatable_can_page_sort_and_report_filtered_and_total_counts(): void
    {
        $this->actingAs(User::factory()->it()->create(['name' => 'Zulu']));
        User::factory()->passenger()->create(['name' => 'Group Alpha']);
        User::factory()->driver()->create(['name' => 'Group Beta']);
        $this->getJson('/api/v1/master/accounts?per_page=10&sort=name&direction=desc&q=Group')
            ->assertOk()->assertJsonPath('data.0.name', 'Group Beta')
            ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.unfiltered_total', 3)
            ->assertJsonPath('meta.per_page', 10);
        $this->getJson('/api/v1/master/accounts?per_page=999&sort=invalid&direction=invalid')
            ->assertUnprocessable()->assertJsonValidationErrors(['per_page', 'sort', 'direction']);
    }

    public function test_account_search_treats_single_zero_and_like_characters_as_text(): void
    {
        $this->actingAs(User::factory()->it()->create(['nik' => 'ADMIN']));
        $match = User::factory()->driver()->create(['nik' => '0-DRV', 'name' => 'Tim [AST]!_100%']);
        User::factory()->driver()->create(['nik' => 'ABC', 'name' => 'Tim AST']);

        foreach ([' 0 ', '[AST]!_100%'] as $search) {
            $this->getJson('/api/v1/master/accounts?'.http_build_query(['q' => $search]))
                ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', (string) $match->id);
        }
    }
}
