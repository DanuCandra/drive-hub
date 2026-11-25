<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PresentationAccountSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class InitialAdminCommandTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    public function test_first_it_account_is_created_with_a_hidden_password_prompt(): void
    {
        $this->artisan('drivehub:create-admin', ['--nik' => '00000001', '--name' => 'IT Tester'])
            ->expectsQuestion('Kata sandi (minimal 8 karakter)', 'test-only-password-2026')
            ->expectsQuestion('Ulangi kata sandi', 'test-only-password-2026')->assertExitCode(0);
        $user = User::query()->sole();
        $this->assertSame('00000001', $user->nik);
        $this->assertSame('it', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('test-only-password-2026', $user->password));
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.initial_admin_created', 'subject_id' => $user->id]);
    }

    public function test_existing_it_accounts_and_existing_niks_are_not_overwritten(): void
    {
        $user = User::factory()->it()->create(['nik' => '00000001']);
        $this->artisan('drivehub:create-admin', ['--nik' => '00000002', '--name' => 'Another'])->assertExitCode(1);
        $this->assertDatabaseCount('users', 1);
        $this->assertSame($user->nik, User::query()->sole()->nik);
    }

    public function test_short_or_mismatched_password_does_not_insert_an_account(): void
    {
        $this->artisan('drivehub:create-admin', ['--nik' => '00000001', '--name' => 'IT Tester'])
            ->expectsQuestion('Kata sandi (minimal 8 karakter)', 'short')
            ->expectsQuestion('Ulangi kata sandi', 'different')->assertExitCode(1);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_requested_seed_is_idempotent_and_does_not_reset_a_changed_password(): void
    {
        $this->seed(PresentationAccountSeeder::class);
        $user = User::query()->where('nik', 'IT001')->sole();
        $this->assertSame('IT001', $user->nik);
        $this->assertSame('Admin IT', $user->name);
        $this->assertTrue(Hash::check('123', $user->password));
        $this->assertFalse($user->must_change_password);
        $user->forceFill(['password' => 'Changed8', 'must_change_password' => false])->save();
        $this->seed(PresentationAccountSeeder::class);
        $this->assertDatabaseCount('users', 39);
        $this->assertTrue(Hash::check('Changed8', $user->fresh()->password));
        $this->assertFalse($user->fresh()->must_change_password);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_seeded_account_can_enter_the_dashboard_without_changing_its_password(): void
    {
        $this->withoutVite();
        $this->seed(PresentationAccountSeeder::class);
        $this->postJson('/api/v1/auth/login', ['nik' => 'IT001', 'password' => '123'])
            ->assertOk()->assertJsonPath('data.nik', 'IT001');
        $this->get('/review/design')->assertOk();
        $this->get('/review/account')->assertOk();
        $this->patchJson('/api/v1/auth/password', [
            'current_password' => '123', 'password' => 'Changed8', 'password_confirmation' => 'Changed8',
        ])->assertNoContent();
        $this->getJson('/api/v1/auth/me')->assertJsonPath('data.must_change_password', false);
        $this->get('/review/design')->assertOk();
    }

    public function test_legacy_password_change_flag_does_not_block_the_dashboard(): void
    {
        $this->withoutVite();
        $account = User::factory()->it()->create(['must_change_password' => true]);

        $this->actingAs($account)->get('/review/design')->assertOk();
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.nik', $account->nik);
    }
}
