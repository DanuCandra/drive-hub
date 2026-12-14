<?php

namespace Tests\Feature;

use App\Models\User;
use App\SmtpConnection;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SmtpSettingsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string URL = '/api/v1/admin/settings/smtp';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    public function test_only_it_can_read_save_or_test_smtp_settings(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->actingAs(User::factory()->ga()->create());
        DB::table('role_permissions')->insert([['role' => 'ga', 'ability' => 'settings.view'], ['role' => 'ga', 'ability' => 'settings.edit']]);

        $this->get('/admin/ga/settings')->assertNotFound();
        $this->getJson(self::URL)->assertForbidden();
        $this->putJson(self::URL, $this->input())->assertForbidden();
        $this->postJson(self::URL.'/test', $this->input())->assertForbidden();
    }

    public function test_saving_encrypts_the_password_and_never_includes_it_in_workspace_responses_or_audit(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $this->get('/admin/it/settings')->assertOk()->assertSee('Server SMTP')->assertSee('Tes koneksi')
            ->assertSee('form-password-toggle', false)->assertSee('data-smtp-password-toggle', false);
        $this->getJson(self::URL)->assertOk()->assertJsonPaths(['data.host' => null, 'data.port' => 587, 'data.has_password' => false]);

        $first = $this->putJson(self::URL, $this->input())->assertOk()
            ->assertJsonPaths(['data.host' => 'smtp.example.test', 'data.has_password' => true, 'data.revision' => 2])
            ->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.encrypted_password');
        $encrypted = DB::table('smtp_settings')->value('encrypted_password');
        $this->assertSame(' secret-test ', Crypt::decryptString($encrypted));
        $this->assertStringNotContainsString($encrypted, $first->getContent());
        $this->assertStringNotContainsString('secret-test', DB::table('audit_logs')->where('action', 'smtp_settings.updated')->value('after_values'));

        $this->putJson(self::URL, $this->input(['revision' => 2, 'password' => null, 'from_name' => 'DriveHub Laporan']))->assertOk();
        $this->assertSame($encrypted, DB::table('smtp_settings')->value('encrypted_password'));
        $this->getJson(self::URL)->assertHeader('Cache-Control', 'no-store, private')->assertJsonMissingPath('data.encrypted_password');
        $this->putJson(self::URL, $this->input(['revision' => 2]))->assertConflict();
    }

    public function test_test_uses_the_current_form_and_only_reuses_the_saved_password_for_the_same_server(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $this->putJson(self::URL, $this->input())->assertOk();
        $probe = $this->mock(SmtpConnection::class);
        $probe->shouldReceive('check')->once()->with('smtp.example.test', 587, 'starttls', 'mailuser', ' secret-test ')->andReturnNull();
        $probe->shouldReceive('check')->once()->with('next.example.test', 465, 'tls', 'mailuser', 'test-other')->andReturn('Koneksi SMTP gagal.');

        $this->postJson(self::URL.'/test', $this->input(['revision' => 2, 'password' => null, 'from_address' => null]))
            ->assertOk()->assertJsonPath('data.message', 'Koneksi dan autentikasi SMTP berhasil.');
        $this->postJson(self::URL.'/test', $this->input(['revision' => 2, 'host' => 'next.example.test', 'password' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->postJson(self::URL.'/test', $this->input(['revision' => 2, 'host' => 'next.example.test', 'port' => 465, 'encryption' => 'tls', 'password' => 'test-other']))
            ->assertUnprocessable()->assertJsonPath('message', 'Koneksi SMTP gagal.');
        $this->assertDatabaseHas('smtp_settings', ['host' => 'smtp.example.test', 'revision' => 2]);
        $this->assertDatabaseCount('audit_logs', 3);
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'smtp_settings.tested')->count());
        $testAudits = DB::table('audit_logs')->where('action', 'smtp_settings.tested')->orderBy('id')->pluck('after_values');
        $this->assertStringContainsString('"status":"Berhasil"', (string) $testAudits[0]);
        $this->assertStringContainsString('"status":"Gagal"', (string) $testAudits[1]);
        $this->assertStringContainsString('Koneksi SMTP gagal.', (string) $testAudits[1]);
        foreach (DB::table('audit_logs')->pluck('after_values') as $payload) {
            $this->assertStringNotContainsString('secret-test', (string) $payload);
            $this->assertStringNotContainsString('test-other', (string) $payload);
        }
    }

    public function test_invalid_host_and_unencrypted_credentials_are_rejected_before_connecting(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $this->mock(SmtpConnection::class)->shouldNotReceive('check');

        $this->postJson(self::URL.'/test', $this->input(['host' => 'smtp://example.test:25', 'port' => 65536, 'encryption' => 'none']))
            ->assertUnprocessable()->assertJsonValidationErrors(['host', 'port', 'username', 'password']);
    }

    /** @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function input(array $overrides = []): array
    {
        return array_replace([
            'host' => 'smtp.example.test', 'port' => 587, 'encryption' => 'starttls', 'username' => 'mailuser',
            'password' => ' secret-test ', 'from_address' => 'drivehub@example.test', 'from_name' => 'AST DriveHub', 'revision' => 1,
        ], $overrides);
    }
}
