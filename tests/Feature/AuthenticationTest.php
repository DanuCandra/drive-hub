<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    public function test_login_preserves_nik_and_returns_only_the_signed_in_account(): void
    {
        $user = User::factory()->driver()->create(['nik' => '00001234']);
        $this->withSession(['_token' => 'before-login']);
        $oldSession = session()->getId();
        $this->postJson('/api/v1/auth/login', ['nik' => '00001234', 'password' => 'password', 'role' => 'it'])
            ->assertOk()->assertExactJson(['data' => [
                'id' => (string) $user->id, 'nik' => '00001234', 'name' => $user->name,
                'role' => 'driver', 'is_active' => true, 'must_change_password' => false,
            ]]);
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($oldSession, session()->getId());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login', 'actor_user_id' => $user->id]);
        $other = User::factory()->passenger()->create();
        $this->getJson('/api/v1/auth/me?user_id='.$other->id)->assertOk()->assertJsonPath('data.id', (string) $user->id);
    }

    #[DataProvider('refusedCredentials')]
    public function test_invalid_password_inactive_and_unknown_roles_have_the_same_error(string $role, bool $active, string $password): void
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => $active]);
        $this->postJson('/api/v1/auth/login', ['nik' => $user->nik, 'password' => $password])
            ->assertUnprocessable()->assertJsonPath('errors.nik.0', 'NIK atau kata sandi belum sesuai.');
        $this->assertGuest();
        $this->assertDatabaseCount('audit_logs', 1);
        $audit = AuditLog::query()->where('action', 'auth.login_failed')->sole();
        $this->assertSame($user->id, $audit->actor_user_id);
        $this->assertSame($user->nik, $audit->after_values['attempted_nik']);
        $this->assertNotEmpty($audit->after_values['failure_reason']);
        $this->assertStringNotContainsString($password, json_encode($audit->after_values, JSON_THROW_ON_ERROR));
    }

    public static function refusedCredentials(): array
    {
        return ['wrong password' => ['driver', true, 'wrong'], 'inactive' => ['user', false, 'password'], 'inactive security' => ['security', false, 'password'], 'unknown role' => ['other', true, 'password']];
    }

    public function test_unknown_nik_and_missing_fields_do_not_create_a_session(): void
    {
        $this->postJson('/api/v1/auth/login', ['nik' => 'does-not-exist', 'password' => 'secret-attempt'])
            ->assertUnprocessable()->assertJsonPath('errors.nik.0', 'NIK atau kata sandi belum sesuai.');
        $this->postJson('/api/v1/auth/login', [])->assertUnprocessable()->assertJsonValidationErrors(['nik', 'password']);
        $this->postJson('/api/v1/auth/login', ['nik' => ['invalid'], 'password' => 'password'])->assertUnprocessable();
        $this->assertGuest();
        $this->assertDatabaseCount('audit_logs', 1);
        $audit = AuditLog::query()->where('action', 'auth.login_failed')->sole();
        $this->assertNull($audit->actor_user_id);
        $this->assertSame('guest', $audit->actor_role);
        $this->assertSame('does-not-exist', $audit->after_values['attempted_nik']);
        $this->assertSame('NIK tidak terdaftar', $audit->after_values['failure_reason']);
        $this->assertStringNotContainsString('secret-attempt', $audit->toJson());
    }

    public function test_repeated_login_attempts_are_limited(): void
    {
        $user = User::factory()->driver()->create();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', ['nik' => $user->nik, 'password' => 'wrong'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/login', ['nik' => $user->nik, 'password' => 'password'])->assertTooManyRequests()->assertHeader('Retry-After');
        $this->assertGuest();
    }

    #[DataProvider('rolePaths')]
    public function test_server_enforces_role_areas(string $role, string $path, bool $allowed): void
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $response = $this->actingAs($user)->get($path);
        if ($allowed && str_starts_with($path, '/review/')) {
            $response->assertRedirect('/admin/'.$role.'/account');
        } else {
            $response->assertStatus($allowed ? 200 : 403);
        }
    }

    public static function rolePaths(): array
    {
        $cases = [];
        foreach (User::ROLES as $role) {
            foreach (['driver', 'user', 'review'] as $area) {
                $cases[$role.' to '.$area] = [$role, '/'.$area.'/account', $area === 'review' ? in_array($role, ['ga', 'it'], true) : $role === $area];
            }
        }

        return $cases;
    }

    public function test_guest_and_disabled_sessions_cannot_read_identity_or_change_password(): void
    {
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->patchJson('/api/v1/auth/password', [])->assertUnauthorized();
        $this->get('/driver')->assertRedirect(route('login', ['next' => '/driver']));
        $user = User::factory()->driver()->create();
        $this->actingAs($user);
        $user->forceFill(['is_active' => false])->save();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->assertGuest();
    }

    public function test_logout_invalidates_session_and_csrf_token(): void
    {
        $user = User::factory()->driver()->create();
        $this->actingAs($user)->withSession(['_token' => 'old-token'])->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->assertGuest();
        $this->assertNotSame('old-token', session()->token());
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.logout', 'actor_user_id' => $user->id, 'actor_role' => 'driver']);
        Auth::forgetGuards();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_admin_logout_records_audit_log(): void
    {
        $admin = User::factory()->it()->create();
        $this->actingAs($admin)->post('/admin/logout')->assertRedirect(route('login'));
        $this->assertGuest();
        $audit = AuditLog::query()->where('action', 'auth.logout')->sole();
        $this->assertSame($admin->id, $audit->actor_user_id);
        $this->assertSame('it', $audit->actor_role);
        $this->assertSame('Dashboard IT', $audit->after_values['portal']);
    }

    public function test_cached_clients_cannot_open_or_mutate_retired_attendance_flows(): void
    {
        $this->actingAs(User::factory()->driver()->create());

        $this->getJson('/api/v1/portal/overview')->assertGone();
        $this->postJson('/api/v1/portal/early-clock-in')->assertGone();
        $this->postJson('/api/v1/portal/departure/drive-in')->assertGone();
        $this->postJson('/api/v1/portal/sessions/1/clock-out')->assertGone();
        $this->getJson('/api/v1/auth/me')->assertOk();
    }

    public function test_password_change_hashes_the_new_password_and_never_audits_secrets(): void
    {
        $user = User::factory()->driver()->create();
        $newPassword = 'a-longer-password-2026';
        $this->actingAs($user)->patchJson('/api/v1/auth/password', [
            'current_password' => 'password', 'password' => $newPassword, 'password_confirmation' => $newPassword,
        ])->assertNoContent();
        $this->assertTrue(Hash::check($newPassword, $user->fresh()->password));
        $this->assertFalse(Hash::check('password', $user->fresh()->password));
        $this->getJson('/api/v1/auth/me')->assertOk();
        $audit = AuditLog::query()->where('action', 'auth.password_changed')->firstOrFail();
        $this->assertSame($user->id, $audit->actor_user_id);
        $this->assertNull($audit->before_values);
        $this->assertNull($audit->after_values);
        $this->assertStringNotContainsString($newPassword, $audit->toJson());
    }

    #[DataProvider('invalidPasswords')]
    public function test_invalid_password_changes_preserve_the_existing_password(array $changes, string $field): void
    {
        $user = User::factory()->driver()->create();
        $data = array_replace(['current_password' => 'password', 'password' => 'new-password-2026', 'password_confirmation' => 'new-password-2026'], $changes);
        $this->actingAs($user)->patchJson('/api/v1/auth/password', $data)->assertUnprocessable()->assertJsonValidationErrors([$field]);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public static function invalidPasswords(): array
    {
        return [
            'wrong current' => [['current_password' => 'wrong'], 'current_password'],
            'too short' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
            'mismatch' => [['password_confirmation' => 'different'], 'password'],
            'same old' => [['password' => 'password', 'password_confirmation' => 'password'], 'password'],
            'bcrypt byte limit' => [['password' => str_repeat('長', 30), 'password_confirmation' => str_repeat('長', 30)], 'password'],
        ];
    }

    public function test_an_older_session_is_revoked_after_password_changes_elsewhere(): void
    {
        $user = User::factory()->driver()->create();
        $guard = Auth::guard('web');
        $session = [$guard->getName() => $user->id, 'password_hash_web' => $guard->hashPasswordForCookie($user->password)];
        $user->forceFill(['password' => 'changed-elsewhere-2026'])->save();
        Auth::forgetGuards();
        $this->withSession($session)->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_csrf_is_enforced_on_real_login_requests(): void
    {
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $user = User::factory()->driver()->create();
        $this->postJson('/api/v1/auth/login', ['nik' => $user->nik, 'password' => 'password'])->assertStatus(419);
        $this->assertGuest();
        $this->withSession(['_token' => 'valid-token'])->withHeader('X-CSRF-TOKEN', 'valid-token')
            ->postJson('/api/v1/auth/login', ['nik' => $user->nik, 'password' => 'password'])->assertOk();
    }

    public function test_login_issues_persistent_httponly_remember_cookie_and_restores_session_for_all_roles(): void
    {
        $recallerName = Auth::guard('web')->getRecallerName();

        foreach (User::ROLES as $role) {
            $user = User::factory()->create(['role' => $role, 'is_active' => true]);
            $this->unencryptedCookies = [];
            $this->flushSession();
            Auth::forgetGuards();

            $login = $this->postJson('/api/v1/auth/login', ['nik' => $user->nik, 'password' => 'password'])->assertOk();
            $cookie = collect($login->headers->getCookies())->first(fn ($item): bool => $item->getName() === $recallerName);

            $this->assertNotNull($cookie, "Recaller cookie missing for role {$role}");
            $this->assertTrue($cookie->isHttpOnly());
            $this->assertGreaterThan(now()->addDays(300)->getTimestamp(), $cookie->getExpiresTime());
            $this->assertNotEmpty($user->fresh()->remember_token);

            $rawCookie = $cookie->getValue();
            $this->flushSession();
            Auth::forgetGuards();

            $restored = $this->withCredentials()
                ->withUnencryptedCookie($recallerName, (string) $rawCookie)
                ->getJson('/api/v1/auth/me')
                ->assertOk()
                ->assertJsonPath('data.id', (string) $user->id)
                ->assertJsonPath('data.role', $role);

            $refreshedCookie = collect($restored->headers->getCookies())->first(fn ($item): bool => $item->getName() === $recallerName);
            $this->assertNotNull($refreshedCookie);
            $this->assertGreaterThan(now()->addDays(300)->getTimestamp(), $refreshedCookie->getExpiresTime());
        }
    }

    public function test_logout_revokes_persistent_remember_cookie_for_mobile_and_admin(): void
    {
        $recallerName = Auth::guard('web')->getRecallerName();

        $driver = User::factory()->driver()->create();
        $login = $this->postJson('/api/v1/auth/login', ['nik' => $driver->nik, 'password' => 'password'])->assertOk();
        $driverCookie = collect($login->headers->getCookies())->first(fn ($item): bool => $item->getName() === $recallerName);
        $this->assertNotNull($driverCookie);
        $oldDriverToken = $driver->fresh()->remember_token;

        $this->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->assertNotSame($oldDriverToken, $driver->fresh()->remember_token);

        $this->flushSession();
        Auth::forgetGuards();
        $this->withCredentials()
            ->withUnencryptedCookie($recallerName, (string) $driverCookie->getValue())
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $this->unencryptedCookies = [];
        $admin = User::factory()->it()->create();
        $adminLogin = $this->postJson('/api/v1/auth/login', ['nik' => $admin->nik, 'password' => 'password'])->assertOk();
        $adminCookie = collect($adminLogin->headers->getCookies())->first(fn ($item): bool => $item->getName() === $recallerName);
        $this->assertNotNull($adminCookie);

        $this->post('/admin/logout')->assertRedirect(route('login'));
        $this->flushSession();
        Auth::forgetGuards();
        $this->withCredentials()
            ->withUnencryptedCookie($recallerName, (string) $adminCookie->getValue())
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }

    public function test_password_change_and_deactivation_revoke_old_remember_cookies_safely(): void
    {
        $recallerName = Auth::guard('web')->getRecallerName();
        $user = User::factory()->driver()->create();

        $login = $this->postJson('/api/v1/auth/login', ['nik' => $user->nik, 'password' => 'password'])->assertOk();
        $oldCookie = collect($login->headers->getCookies())->first(fn ($item): bool => $item->getName() === $recallerName);
        $this->assertNotNull($oldCookie);

        $passwordChange = $this->patchJson('/api/v1/auth/password', [
            'current_password' => 'password',
            'password' => 'new-persistent-password-2026',
            'password_confirmation' => 'new-persistent-password-2026',
        ])->assertNoContent();
        $newCookie = collect($passwordChange->headers->getCookies())->first(fn ($item): bool => $item->getName() === $recallerName);
        $this->assertNotNull($newCookie);

        $this->flushSession();
        Auth::forgetGuards();
        $this->withCredentials()
            ->withUnencryptedCookie($recallerName, (string) $oldCookie->getValue())
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();

        $this->flushSession();
        Auth::forgetGuards();
        $this->withCredentials()
            ->withUnencryptedCookie($recallerName, (string) $newCookie->getValue())
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', (string) $user->id);

        $user->forceFill(['is_active' => false])->save();
        $this->flushSession();
        Auth::forgetGuards();
        $this->withCredentials()
            ->withUnencryptedCookie($recallerName, (string) $newCookie->getValue())
            ->getJson('/api/v1/auth/me')
            ->assertUnauthorized();
    }
}
