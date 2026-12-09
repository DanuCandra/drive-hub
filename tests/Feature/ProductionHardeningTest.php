<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ProductionHardeningTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    public function test_trusted_proxies_defaults_to_wildcard_for_reverse_proxies_like_nginx_proxy_manager(): void
    {
        $this->assertSame('*', config('trustedproxy.proxies'));

        $response = $this->withServerVariables([
            'REMOTE_ADDR' => '172.18.0.2',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.45',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'drivehub.ast.co.id',
            'HTTP_X_FORWARDED_PORT' => '443',
        ])->get('/admin/it');

        $response->assertRedirect('https://drivehub.ast.co.id/login?next=%2Fadmin%2Fit');
    }

    public function test_sign_in_behind_reverse_proxy_records_client_ip_in_audit_log(): void
    {
        $user = User::factory()->it()->create(['nik' => 'IT900', 'password' => 'secret1234']);

        $this->withServerVariables([
            'REMOTE_ADDR' => '172.18.0.2',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.77',
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'HTTP_X_FORWARDED_HOST' => 'drivehub.ast.co.id',
            'HTTP_X_FORWARDED_PORT' => '443',
        ])->postJson('/api/v1/auth/login', [
            'nik' => 'IT900',
            'password' => 'secret1234',
        ])->assertOk();

        $log = AuditLog::query()->where('actor_user_id', $user->id)->where('action', 'auth.login')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('198.51.100.77', $log->ip_address);
    }

    public function test_narrowed_trusted_proxies_ignores_spoofed_headers_from_untrusted_ips(): void
    {
        config(['trustedproxy.proxies' => '10.0.0.5']);
        $user = User::factory()->it()->create(['nik' => 'IT901', 'password' => 'secret1234']);

        $this->withServerVariables([
            'REMOTE_ADDR' => '192.168.1.99',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.99',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ])->postJson('/api/v1/auth/login', [
            'nik' => 'IT901',
            'password' => 'secret1234',
        ])->assertOk();

        $log = AuditLog::query()->where('actor_user_id', $user->id)->where('action', 'auth.login')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('192.168.1.99', $log->ip_address);
    }
}
