<?php

namespace Tests\Feature;

use App\AdminPermissions;
use App\Http\Resources\Api\V1\AdminAccountResource;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SidebarPermissionsTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    private function grant(array $abilities): void
    {
        foreach ($abilities as $ability) {
            DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => $ability, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_read_only_ga_accounts_page_hides_mutation_buttons_and_rejects_write_requests(): void
    {
        $this->grant(['master.accounts.view']);
        $ga = User::factory()->ga()->create();
        $it = User::factory()->it()->create();
        $target = User::factory()->driver()->create();
        $this->actingAs($ga);
        $this->get('/admin/ga/accounts')->assertOk()->assertDontSee('id="account-add"', false)->assertSee('data-can-edit="false"', false)->assertSee('data-can-delete="false"', false);
        $this->getJson('/api/v1/master/accounts')->assertOk()->assertJsonCount(2, 'data')->assertDontSee($it->nik);
        $this->getJson('/api/v1/master/accounts/'.$target->id)->assertOk();
        $this->postJson('/api/v1/master/accounts', [])->assertForbidden();
        $this->putJson('/api/v1/master/accounts/'.$target->id, [])->assertForbidden();
        $this->deleteJson('/api/v1/master/accounts/'.$target->id, [])->assertForbidden();
    }

    public function test_ga_with_granted_crud_can_manage_regular_accounts_and_is_recorded_as_ga(): void
    {
        $this->grant(['master.accounts.view', 'master.accounts.create', 'master.accounts.edit', 'master.accounts.delete']);
        $this->actingAs(User::factory()->ga()->create());
        $response = $this->postJson('/api/v1/master/accounts', ['nik' => 'TEST-GA-001', 'name' => 'Akun Baru', 'role' => 'user', 'is_active' => true, 'password' => 'Initial123!'])->assertCreated();
        $id = $response->json('data.id');
        $updated = $this->putJson('/api/v1/master/accounts/'.$id, ['nik' => 'TEST-GA-001', 'name' => 'Diubah GA', 'role' => 'driver', 'is_active' => true, 'revision' => $response->json('data.revision')])->assertOk();
        $this->deleteJson('/api/v1/master/accounts/'.$id, ['revision' => $updated->json('data.revision')])->assertNoContent();
        $this->assertDatabaseHas('audit_logs', ['actor_role' => 'ga', 'action' => 'master.accounts.deleted', 'subject_id' => $id]);
    }

    public function test_account_permission_cannot_promote_ga_or_other_accounts_to_it_or_modify_existing_it(): void
    {
        $this->grant(['master.accounts.view', 'master.accounts.create', 'master.accounts.edit', 'master.accounts.delete']);
        $it = User::factory()->it()->create();
        $ga = User::factory()->ga()->create();
        $this->actingAs($ga);
        $this->getJson('/api/v1/master/accounts/'.$it->id)->assertForbidden();
        $this->putJson('/api/v1/master/accounts/'.$it->id, ['nik' => $it->nik, 'name' => 'Changed', 'role' => 'ga', 'is_active' => true, 'revision' => AdminAccountResource::revision($it)])->assertForbidden();
        $this->postJson('/api/v1/master/accounts', ['nik' => 'IT-FORGED', 'name' => 'Forged', 'role' => 'it', 'is_active' => true, 'password' => 'Initial123!'])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->deleteJson('/api/v1/master/accounts/'.$it->id, ['revision' => AdminAccountResource::revision($it)])->assertForbidden();
        $this->assertSame('it', $it->fresh()->role);
    }

    public function test_obsolete_access_grant_cannot_open_it_only_permissions_or_smtp(): void
    {
        $this->grant(['access.view']);
        $this->actingAs(User::factory()->ga()->create());
        $this->get('/admin/ga/access')->assertNotFound();
        $this->getJson('/api/v1/admin/permissions/ga')->assertForbidden();
        $this->putJson('/api/v1/admin/permissions/ga', ['permissions' => AdminPermissions::abilities()])->assertForbidden();
        $this->get('/admin/ga/settings')->assertNotFound();
        $this->getJson('/api/v1/admin/settings/smtp')->assertForbidden();
        $this->assertDatabaseCount('role_permissions', 1);
    }

    public function test_catalog_uses_sidebar_groups_and_covers_admin_menus(): void
    {
        $this->grant(['master.standards.view', 'attendance.review']);
        $this->actingAs(User::factory()->it()->create());
        $response = $this->getJson('/api/v1/admin/permissions/ga')->assertOk()->assertJsonPath('data.permissions', []);
        $groups = $response->json('data.groups');
        foreach (['master.accounts', 'master.drivers', 'master.passengers', 'master.vehicles', 'master.locations'] as $key) {
            $this->assertSame('Master Data', $groups[$key]['category']);
        }
        foreach (['dashboard', 'services', 'attendance', 'reports', 'reports.monthly', 'audit', 'settings'] as $key) {
            $this->assertArrayHasKey($key, $groups);
        }
        $this->assertArrayNotHasKey('access', $groups);
        $this->assertArrayNotHasKey('master.standards', $groups);
    }

    public function test_revoking_last_master_menu_hides_the_whole_group_from_ga_sidebar(): void
    {
        $this->grant(['master.accounts.view']);
        $ga = User::factory()->ga()->create();
        $this->actingAs($ga)->get('/admin/ga/account')->assertOk()->assertSee('Master Data');
        DB::table('role_permissions')->where('role', 'ga')->delete();
        $this->get('/admin/ga/account')->assertOk()->assertDontSee('Master Data');
        $this->get('/admin/ga/accounts')->assertNotFound();
        $this->getJson('/api/v1/master/accounts')->assertForbidden();
    }

    public function test_search_catalog_only_contains_authorized_and_available_ga_destinations(): void
    {
        $this->grant(['master.vehicles.view', 'reports.view']);
        $this->actingAs(User::factory()->ga()->create());
        $response = $this->get('/admin/ga/account')->assertOk();
        preg_match('/<template id="admin-search-data">(.*?)<\/template>/s', $response->getContent(), $matches);
        $this->assertCount(2, $matches);
        $this->assertStringContainsString('/admin/ga/vehicles', $matches[1]);
        $this->assertStringContainsString('/admin/ga/account', $matches[1]);
        $this->assertStringContainsString('/admin/ga/reports"', $matches[1]);
        $this->assertStringNotContainsString('/admin/ga/reports-monthly"', $matches[1]);
        foreach (['accounts', 'drivers', 'access', 'audit', 'settings'] as $section) {
            $this->assertStringNotContainsString('/admin/ga/'.$section.'"', $matches[1]);
        }
    }

    public function test_daily_access_does_not_grant_monthly_access_or_export(): void
    {
        $this->grant(['reports.view', 'reports.export']);
        $this->actingAs(User::factory()->ga()->create());

        $navigation = $this->get('/admin/ga/account')->assertOk()->viewData('navigation');
        $this->assertTrue($navigation->has('reports'));
        $this->assertFalse($navigation->has('reports-monthly'));
        $this->getJson('/api/v1/admin/reports/attendance/monthly')->assertForbidden();
        $this->getJson('/api/v1/admin/reports/attendance/monthly/export')->assertForbidden();
        $this->get('/admin/ga/reports/monthly/1')->assertForbidden();
    }

    public function test_it_changes_remove_ga_navigation_and_api_access_on_the_next_request(): void
    {
        $it = User::factory()->it()->create();
        $ga = User::factory()->ga()->create();
        $editUrl = '/api/v1/admin/permissions/ga';

        $revision = $this->actingAs($it)->getJson($editUrl)->assertOk()->json('data.revision');
        $saved = $this->putJson($editUrl, ['revision' => $revision, 'permissions' => ['master.vehicles.view']])->assertOk();
        $this->withSession(['drivehub.auth_role' => 'ga'])->actingAs($ga)
            ->get('/admin/ga/account')->assertSee('/admin/ga/vehicles');
        $this->getJson('/api/v1/master/vehicles')->assertOk();

        $this->withSession(['drivehub.auth_role' => 'it'])->actingAs($it)
            ->putJson($editUrl, ['revision' => $saved->json('data.revision'), 'permissions' => []])->assertOk();
        $this->withSession(['drivehub.auth_role' => 'ga'])->actingAs($ga)
            ->get('/admin/ga/account')->assertDontSee('/admin/ga/vehicles');
        $this->getJson('/api/v1/master/vehicles')->assertForbidden();
    }
}
