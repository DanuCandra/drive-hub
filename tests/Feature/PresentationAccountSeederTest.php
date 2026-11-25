<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\PresentationAccountSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PresentationAccountSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    #[DataProvider('roleAccounts')]
    public function test_each_role_can_log_in_with_the_requested_initial_password(string $nik, string $role): void
    {
        $this->seed(PresentationAccountSeeder::class);

        $this->postJson('/api/v1/auth/login', ['nik' => $nik, 'password' => '123'])
            ->assertOk()->assertJsonPath('data.role', $role)
            ->assertJsonPath('data.must_change_password', false);
        $this->assertDatabaseCount('users', 39);
        $this->assertDatabaseCount('work_sessions', 0);
        $this->assertDatabaseCount('role_permissions', 0);
    }

    /** @return array<string, array{string, string}> */
    public static function roleAccounts(): array
    {
        return [
            'it' => ['IT001', 'it'],
            'ga' => ['GA001', 'ga'],
            'driver' => ['DRV001', 'driver'],
            'user' => ['USR001', 'user'],
        ];
    }

    public function test_rerun_preserves_existing_password_name_and_status(): void
    {
        $this->seed(PresentationAccountSeeder::class);
        $driver = User::query()->where('nik', 'DRV001')->firstOrFail();
        $driver->forceFill(['name' => 'Nama Baru', 'password' => 'Changed123', 'is_active' => false])->save();

        $this->seed(PresentationAccountSeeder::class);

        $this->assertDatabaseCount('users', 39);
        $this->assertDatabaseCount('audit_logs', 0);
        $driver->refresh();
        $this->assertSame('Nama Baru', $driver->name);
        $this->assertFalse($driver->is_active);
        $this->assertTrue(Hash::check('Changed123', $driver->password));
    }

    public function test_conflicting_nik_role_rolls_back_all_new_accounts(): void
    {
        $existing = User::factory()->driver()->create(['nik' => 'GA001']);

        try {
            $this->seed(PresentationAccountSeeder::class);
            $this->fail('Conflicting role must be rejected.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('GA001', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 1);
        $this->assertSame('driver', $existing->fresh()->role);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_example_credentials_are_rejected_in_production(): void
    {
        $this->app->instance('env', 'production');

        try {
            $this->app->make(PresentationAccountSeeder::class)->run();
            $this->fail('Production must be rejected.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('local or testing', $exception->getMessage());
        }

        $this->assertDatabaseCount('users', 0);
    }
}
