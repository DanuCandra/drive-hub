<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReportScheduleSettingsTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string URL = '/api/v1/admin/settings/report-schedules';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    public function test_ga_needs_schedule_permissions_and_never_sees_smtp_settings(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->actingAs(User::factory()->ga()->create());
        $this->getJson(self::URL)->assertForbidden();
        $this->get('/admin/ga/report-schedules')->assertNotFound();
        $this->grant('settings.view');

        $this->get('/admin/ga/report-schedules')->assertOk()->assertSee('Jadwal Email Laporan')
            ->assertDontSee('Server SMTP');
        $initial = $this->getJson(self::URL)->assertOk()->assertJsonPath('data.can_edit', false);
        $this->putJson(self::URL.'/daily')->assertForbidden();
        $this->grant('settings.edit');
        $this->putJson(self::URL.'/daily', $this->payload($initial->json('data.schedules.daily.revision')))->assertOk();
        $this->getJson('/api/v1/admin/settings/smtp')->assertForbidden();
    }

    public function test_schedules_save_independent_recipients_and_preserve_existing_delivery_addresses(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->it()->create());
        $initial = $this->getJson(self::URL)->assertOk()->assertJsonPaths([
            'data.schedules.daily.send_time' => '07:00', 'data.schedules.daily.is_enabled' => false,
            'data.schedules.monthly.day_of_month' => 1, 'data.schedules.monthly.is_enabled' => false,
        ]);
        $daily = $this->putJson(self::URL.'/daily', $this->payload($initial->json('data.schedules.daily.revision'), [
            'recipients' => ['Office@example.test', 'shift@example.test'],
        ]))->assertOk()->assertJsonPath('data.recipients', ['office@example.test', 'shift@example.test']);
        $this->putJson(self::URL.'/monthly', $this->payload($initial->json('data.schedules.monthly.revision'), [
            'send_time' => '08:45', 'day_of_month' => 31, 'recipients' => ['office@example.test'],
        ]))->assertOk()->assertJsonPaths(['data.send_time' => '08:45', 'data.day_of_month' => 31]);
        $this->putJson(self::URL.'/daily', $this->payload($daily->json('data.revision'), [
            'is_enabled' => false, 'recipients' => [],
        ]))->assertOk()->assertJsonPath('data.recipients', []);

        $this->getJson(self::URL)->assertOk()->assertJsonPaths([
            'data.recipient_options' => ['office@example.test', 'shift@example.test'],
            'data.schedules.daily.recipients' => [], 'data.schedules.daily.is_enabled' => false,
            'data.schedules.monthly.recipients' => ['office@example.test'], 'data.schedules.monthly.is_enabled' => true,
        ]);
        $this->assertDatabaseCount('report_recipients', 2);
        $this->assertDatabaseCount('report_schedule_recipients', 1);
        $this->assertDatabaseHas('report_schedules', ['frequency' => 'monthly', 'timezone' => 'Asia/Jakarta', 'day_of_month' => 31]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'report_schedule.updated']);
        $this->assertDatabaseCount('report_runs', 0);
        Mail::assertNothingOutgoing();
    }

    public function test_validation_and_revision_prevent_invalid_or_stale_schedules(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $initial = $this->getJson(self::URL);
        $daily = $initial->json('data.schedules.daily.revision');
        $monthly = $initial->json('data.schedules.monthly.revision');

        $this->putJson(self::URL.'/daily', $this->payload($daily, ['send_time' => '25:99', 'recipients' => []]))
            ->assertUnprocessable()->assertJsonValidationErrors(['send_time', 'recipients']);
        $this->putJson(self::URL.'/monthly', $this->payload($monthly, ['day_of_month' => 32, 'recipients' => ['office@example.test', 'Office@example.test']]))
            ->assertUnprocessable()->assertJsonValidationErrors(['day_of_month', 'recipients.1']);
        $this->putJson(self::URL.'/daily', $this->payload($daily))->assertOk();
        $this->putJson(self::URL.'/daily', $this->payload($daily, ['send_time' => '08:30']))->assertConflict();
        $this->getJson(self::URL)->assertJsonPath('data.schedules.daily.send_time', '07:15');
    }

    private function grant(string $ability): void
    {
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => $ability]);
    }

    /** @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function payload(string $revision, array $overrides = []): array
    {
        return array_replace(['revision' => $revision, 'send_time' => '07:15', 'is_enabled' => true, 'recipients' => ['office@example.test']], $overrides);
    }
}
