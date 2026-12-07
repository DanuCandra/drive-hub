<?php

namespace Tests\Feature;

use App\AdminPermissions;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RolePermissionTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    public function test_guests_cannot_read_or_change_ga_permissions(): void
    {
        $this->getJson('/api/v1/admin/permissions/ga')->assertUnauthorized();
        $this->putJson('/api/v1/admin/permissions/ga', [])->assertUnauthorized();
    }

    #[DataProvider('unprivilegedRoles')]
    public function test_only_it_can_access_permission_settings(string $role): void
    {
        $this->actingAs(User::factory()->create(['role' => $role]));
        $this->getJson('/api/v1/admin/permissions/ga')->assertForbidden();
        $this->putJson('/api/v1/admin/permissions/ga', [])->assertForbidden();
        $this->get('/admin/it/access')->assertForbidden();
    }

    public static function unprivilegedRoles(): array
    {
        return [['ga'], ['driver'], ['user'], ['security']];
    }

    public function test_it_can_save_permissions_and_ga_gates_apply_them_immediately(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $it = User::factory()->it()->create();
        $ga = User::factory()->ga()->create();
        $this->actingAs($it);
        $before = $this->getJson('/api/v1/admin/permissions/ga')->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data');
        $allowed = ['master.vehicles.view', 'master.vehicles.create', 'master.vehicles.edit', 'master.vehicles.delete'];
        $saved = $this->putJson('/api/v1/admin/permissions/ga', ['permissions' => $allowed, 'revision' => $before['revision']])->assertOk();
        foreach (AdminPermissions::abilities() as $ability) {
            $this->assertSame(in_array($ability, $allowed, true), Gate::forUser($ga)->allows($ability), $ability);
            $this->assertTrue(Gate::forUser($it)->allows($ability));
        }
        $this->assertDatabaseCount('role_permissions', 4);
        $this->assertDatabaseHas('audit_logs', ['action' => 'role_permissions.updated', 'actor_user_id' => $it->id]);
        $this->putJson('/api/v1/admin/permissions/ga', ['permissions' => [], 'revision' => $saved->json('data.revision')])->assertOk()->assertJsonCount(0, 'data.permissions');
        $this->assertFalse(Gate::forUser($ga)->allows('master.vehicles.view'));
        $this->seed(RolePermissionSeeder::class);
        $this->assertDatabaseCount('role_permissions', 0);
    }

    public function test_stale_settings_do_not_overwrite_newer_permissions(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $revision = $this->getJson('/api/v1/admin/permissions/ga')->json('data.revision');
        $this->putJson('/api/v1/admin/permissions/ga', ['permissions' => ['dashboard.view'], 'revision' => $revision])->assertOk();
        $this->putJson('/api/v1/admin/permissions/ga', ['permissions' => [], 'revision' => $revision])->assertConflict();
        $this->assertDatabaseHas('role_permissions', ['role' => 'ga', 'ability' => 'dashboard.view']);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_unknown_it_only_duplicate_and_dependent_permissions_are_rejected(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $revision = $this->getJson('/api/v1/admin/permissions/ga')->json('data.revision');
        foreach ([['access.view'], ['master.standards.view'], ['attendance.review'], ['dashboard.view', 'dashboard.view'], ['master.vehicles.edit'], ['reports.monthly.export', 'reports.view'], ['named' => 'dashboard.view']] as $permissions) {
            $this->putJson('/api/v1/admin/permissions/ga', ['permissions' => $permissions, 'revision' => $revision])->assertUnprocessable();
        }
        $this->putJson('/api/v1/admin/permissions/ga', ['permissions' => [], 'revision' => $revision, 'role' => 'it'])->assertUnprocessable();
        $this->assertDatabaseCount('role_permissions', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_revoked_ga_permissions_block_master_api_reads_and_writes(): void
    {
        $this->actingAs(User::factory()->ga()->create());
        foreach (['drivers', 'passengers', 'vehicles', 'locations'] as $entity) {
            $base = '/api/v1/master/'.$entity;
            $this->getJson($base)->assertForbidden();
            $this->getJson($base.'/999')->assertForbidden();
            $this->postJson($base, [])->assertForbidden();
            $this->putJson($base.'/999', [])->assertForbidden();
        }
        $this->getJson('/api/v1/master/accounts')->assertForbidden();
        $this->getJson('/api/v1/admin/overview')->assertForbidden();
    }

    public function test_an_action_permission_alone_never_bypasses_missing_view_permission(): void
    {
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'master.vehicles.edit', 'created_at' => now(), 'updated_at' => now()]);
        $ga = User::factory()->ga()->create();
        $this->assertFalse(Gate::forUser($ga)->allows('master.vehicles.edit'));
        $this->actingAs($ga)->putJson('/api/v1/master/vehicles/999', [])->assertForbidden();
    }

    public function test_disabled_it_cannot_read_or_change_permissions(): void
    {
        $it = User::factory()->it()->inactive()->create();
        $this->actingAs($it)->getJson('/api/v1/admin/permissions/ga')->assertUnauthorized();
    }

    public function test_revoked_menus_disappear_and_empty_access_still_allows_ga_account_page(): void
    {
        $ga = User::factory()->ga()->create();
        $this->actingAs($ga)->get('/admin/ga')->assertRedirect('/admin/ga/account');
        $response = $this->get('/admin/ga/account')->assertOk();
        $navigation = $response->viewData('navigation');
        $this->assertSame(['account'], $navigation->keys()->all());
        $this->get('/admin/ga/access')->assertNotFound();
    }

    public function test_permission_page_uses_an_inline_checkbox_form_without_a_table_or_modal_editor(): void
    {
        $this->actingAs(User::factory()->it()->create())->get('/admin/it/access')->assertOk()
            ->assertSee('id="permissions-form"', false)->assertSee('id="permissions-options"', false)
            ->assertSee('id="permissions-search"', false)->assertSee('id="permissions-save"', false)
            ->assertDontSee('permissions-editor', false)->assertDontSee('datatables-permissions', false)
            ->assertDontSee('id="app"', false);
    }
}
