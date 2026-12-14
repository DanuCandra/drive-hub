<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminWorkspaceTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    public function test_guests_are_sent_to_login_with_the_admin_return_path(): void
    {
        $this->get('/admin/it/account')->assertRedirect(route('login', ['next' => '/admin/it/account']));
        $this->get('/admin/security')->assertRedirect(route('login', ['next' => '/admin/security']));
    }

    #[DataProvider('workspacePages')]
    public function test_workspace_uses_the_actual_signed_in_account_and_native_blade(string $role, string $section, string $title): void
    {
        $this->seed(RolePermissionSeeder::class);
        $account = User::factory()->create(['role' => $role, 'name' => 'Siti Admin', 'nik' => '000007']);
        $this->actingAs($account)->get('/admin/'.$role.$section)
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertViewIs('admin.workspace')->assertSee($title)
            ->assertSee('Siti Admin')->assertSee('000007')->assertSee('data-sidebar-toggle', false)
            ->assertSee('href="'.route('admin.workspace', ['role' => $role, 'section' => 'account']).'"', false)
            ->assertDontSee('id="app"', false)
            ->assertDontSee('3 Baru')->assertDontSee('Dwi Saputra');
    }

    /** @return array<string, array{string, string, string}> */
    public static function workspacePages(): array
    {
        return [
            'IT home' => ['it', '', 'Dashboard'], 'IT account' => ['it', '/account', 'Ganti kata sandi'],
            'GA home' => ['ga', '', 'Dashboard'], 'GA account' => ['ga', '/account', 'Ganti kata sandi'],
            'Security home' => ['security', '', 'Clock Out'], 'Security account' => ['security', '/account', 'Ganti kata sandi'],
        ];
    }

    #[DataProvider('refusedRoles')]
    public function test_roles_cannot_enter_another_workspace(string $role, string $workspace): void
    {
        $account = User::factory()->create(['role' => $role]);
        $this->actingAs($account)->get('/admin/'.$workspace.'?role='.$workspace)->assertForbidden();
    }

    /** @return array<string, array{string, string}> */
    public static function refusedRoles(): array
    {
        return ['Driver' => ['driver', 'it'], 'User' => ['user', 'ga'], 'GA to IT' => ['ga', 'it'], 'IT to GA' => ['it', 'ga'], 'Security to IT' => ['security', 'it'], 'Security to GA' => ['security', 'ga'], 'IT to Security' => ['it', 'security'], 'GA to Security' => ['ga', 'security'], 'Driver to Security' => ['driver', 'security'], 'User to Security' => ['user', 'security']];
    }

    public function test_security_shell_has_clock_out_history_and_account_without_admin_access(): void
    {
        $this->actingAs(User::factory()->security()->create());

        $response = $this->get('/admin/security')->assertOk()->assertDontSee('id="admin-summary"', false);
        $this->assertSame(['overview', 'history', 'account'], $response->viewData('navigation')->keys()->all());
        $this->get('/admin/security/reports')->assertNotFound();
        $this->getJson('/api/v1/admin/overview')->assertForbidden();
        $this->getJson('/api/v1/master/accounts')->assertForbidden();
        $this->getJson('/api/v1/portal/overview')->assertForbidden();
    }

    public function test_ga_navigation_omits_it_only_and_ungranted_sections(): void
    {
        $this->seed(RolePermissionSeeder::class);
        DB::table('role_permissions')->whereIn('ability', ['master.vehicles.view', 'audit.view'])->delete();
        $account = User::factory()->ga()->create();
        $response = $this->actingAs($account)->get('/admin/ga')->assertOk();
        $navigation = $response->viewData('navigation');
        foreach (['accounts', 'access', 'audit', 'audit-access', 'audit-attendance', 'audit-master', 'audit-reports', 'audit-emails', 'settings', 'vehicles'] as $key) {
            $this->assertFalse($navigation->has($key));
            $this->get('/admin/ga/'.$key)->assertNotFound();
        }
        $this->assertTrue($navigation->has('drivers'));
    }

    public function test_it_navigation_and_search_include_available_pages(): void
    {
        $account = User::factory()->it()->create();
        $response = $this->actingAs($account)->get('/admin/it')->assertOk();
        $response->assertSee('href="'.route('admin.workspace', ['role' => 'it', 'section' => 'audit']).'"', false)
            ->assertSee('data-search-label="semua aktivitas" data-search-group="audit"', false)
            ->assertSee('data-search-label="riwayat akses akun" data-search-group="audit"', false)
            ->assertSee('data-search-label="riwayat absensi" data-search-group="audit"', false)
            ->assertSee('data-search-label="riwayat data master" data-search-group="audit"', false)
            ->assertSee('data-search-label="riwayat laporan &amp; ekspor" data-search-group="audit"', false)
            ->assertSee('data-search-label="riwayat email" data-search-group="audit"', false);
        $this->get('/admin/it/audit')->assertOk()->assertSee('id="admin-audit-log"', false)->assertSee('data-group=""', false);
        $this->get('/admin/it/audit-access')->assertOk()->assertSee('id="admin-audit-log"', false)->assertSee('data-group="access"', false);
        $this->get('/admin/it/audit-attendance')->assertOk()->assertSee('id="admin-audit-log"', false)->assertSee('data-group="attendance"', false);
        $this->get('/admin/it/audit-master')->assertOk()->assertSee('id="admin-audit-log"', false)->assertSee('data-group="master"', false);
        $this->get('/admin/it/audit-reports')->assertOk()->assertSee('id="admin-audit-log"', false)->assertSee('data-group="reports"', false);
        $this->get('/admin/it/audit-emails')->assertOk()->assertSee('id="admin-audit-emails"', false);
        $response->assertSee('data-search-label="dashboard"', false)
            ->assertSee('data-search-label="sesi aktif"', false)
            ->assertSee('data-search-label="absensi driver"', false)
            ->assertSee('data-search-label="laporan harian"', false)
            ->assertSee('data-search-label="rekap bulanan"', false)
            ->assertSee('data-search-label="akun saya"', false)
            ->assertSee('data-search-label="driver"', false)
            ->assertSee('data-search-label="server smtp" data-search-group="configuration"', false)
            ->assertSee('data-search-label="jadwal email laporan" data-search-group="configuration"', false)
            ->assertSee('href="'.route('admin.workspace', ['role' => 'it', 'section' => 'settings']).'"', false);
    }

    public function test_unknown_sections_and_roles_are_not_exposed_and_master_writes_are_unavailable(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $this->get('/admin/driver')->assertNotFound();
        $this->get('/admin/it/nonexistent')->assertNotFound();
        $this->post('/admin/it/accounts', ['name' => 'Changed'])->assertMethodNotAllowed();
    }

    public function test_the_authenticated_workspace_is_available_in_production(): void
    {
        $account = User::factory()->it()->create();
        $this->app['env'] = 'production';
        $this->actingAs($account)->get('/admin/it')->assertOk();
    }

    public function test_revoking_dashboard_permission_blocks_ga_summary_but_not_its_own_account(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->actingAs(User::factory()->ga()->create())->get('/admin/ga')->assertOk();
        DB::table('role_permissions')->where('role', 'ga')->where('ability', 'dashboard.view')->delete();
        $this->get('/admin/ga')->assertRedirect('/admin/ga/account');
        $this->get('/admin/ga/account')->assertOk();
    }

    public function test_legacy_admin_paths_redirect_to_the_appropriate_native_workspace(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $this->get('/review/design')->assertRedirect('/admin/it');
        $this->get('/review/master/accounts')->assertRedirect('/admin/it');
        $this->get('/review/account')->assertRedirect('/admin/it/account');
    }

    public function test_account_names_are_escaped(): void
    {
        $name = '<script>alert("xss")</script>';
        $this->actingAs(User::factory()->it()->create(['name' => $name]))->get('/admin/it/account')
            ->assertOk()->assertSee($name)->assertDontSee($name, false);
    }

    public function test_native_logout_requires_csrf_and_clears_the_authenticated_session(): void
    {
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $account = User::factory()->security()->create();
        $this->actingAs($account)->post('/admin/logout')->assertStatus(419);
        $this->assertAuthenticatedAs($account);
        $this->get('/admin/logout')->assertMethodNotAllowed();
        $this->withSession(['_token' => 'logout-token'])->post('/admin/logout', ['_token' => 'logout-token'])
            ->assertRedirect('/login');
        $this->assertGuest();
        $this->assertNotSame('logout-token', session()->token());
        Auth::forgetGuards();
        $this->get('/admin/security')->assertRedirect(route('login', ['next' => '/admin/security']));
    }

    public function test_inactive_accounts_cannot_keep_using_the_admin_workspace(): void
    {
        $account = User::factory()->it()->create();
        $this->actingAs($account);
        $account->forceFill(['is_active' => false])->save();
        $this->get('/admin/it')->assertRedirect('/login');
        $this->assertGuest();
    }
}
