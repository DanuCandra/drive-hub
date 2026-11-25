<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DriverPortalShellTest extends TestCase
{
    #[DataProvider('frontendPaths')]
    public function test_entry_points_do_not_expose_protected_portals_to_guests(string $path): void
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
            $response->assertRedirect('/login');
        }
    }

    /** @return array<string, array{string}> */
    public static function frontendPaths(): array
    {
        return [
            'login' => ['/login'],
            'portal' => ['/driver'],
            'deep link' => ['/driver/account'],
            'user portal' => ['/user'],
            'user deep link' => ['/user/service'],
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
