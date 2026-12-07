<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DriverPortalShellTest extends TestCase
{
    #[DataProvider('frontendPaths')]
    public function test_entry_points_do_not_expose_protected_portals_to_guests(string $path, bool $resume = false): void
    {
        $this->withoutVite();
        config([
            'session.driver' => 'array',
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => database_path('__prototype_without_database__/missing.sqlite'),
        ]);

        $response = $this->get($path);
        if ($path === '/login') {
            $response->assertOk()->assertViewIs('app')->assertSee('<div id="app"></div>', false);
        } else {
            $response->assertRedirect(route('login', $resume ? ['next' => $path] : []));
        }
    }

    /** @return array<string, array{0: string, 1?: bool}> */
    public static function frontendPaths(): array
    {
        return [
            'login' => ['/login'],
            'portal' => ['/driver', true],
            'driver history' => ['/driver/riwayat', true],
            'legacy driver account link' => ['/driver/account', true],
            'legacy driver service link' => ['/driver/service', true],
            'user portal' => ['/user', true],
            'user history' => ['/user/riwayat', true],
            'security history' => ['/admin/security/history', true],
            'user deep link' => ['/user/service', true],
            'legacy history link with query' => ['/user/history?month=2026-12', true],
            'review portal' => ['/review'],
            'review deep link' => ['/review/history'],
        ];
    }

    public function test_unknown_api_paths_are_not_captured_by_the_frontend(): void
    {
        $this->getJson('/api/v1/trips')->assertNotFound();
    }

    public function test_demo_login_does_not_create_a_backend_sign_in_endpoint(): void
    {
        $this->post('/login', ['nik' => 'DRV001', 'password' => 'drivehub'])
            ->assertMethodNotAllowed();
    }
}
