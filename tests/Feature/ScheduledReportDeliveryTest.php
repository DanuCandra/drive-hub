<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WorkSession;
use App\ReportEmailSender;
use App\ScheduledAttendanceReport;
use App\SmtpConnection;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class ScheduledReportDeliveryTest extends TestCase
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

    #[TestWith(['daily', []])]
    #[TestWith(['monthly', ['period_mode' => 'custom', 'period_start' => '2026-11-05', 'period_end' => '2026-11-22', 'send_on_date' => '2026-12-04']])]
    public function test_rescheduling_a_sent_report_sends_once_at_the_new_time(string $frequency, array $fields): void
    {
        Storage::fake('local');
        $this->travelTo('2026-12-04 07:00:00 Asia/Jakarta');
        $this->actingAs(User::factory()->it()->create());
        $this->configureSmtp();
        $this->expectAcceptedEmails(2);
        $initial = $this->saveSchedule($frequency, $fields);

        $this->artisan("drivehub:reports-$frequency")->assertSuccessful();
        $original = DB::table('report_runs')->sole();
        $this->assertDatabaseHas('report_deliveries', ['report_run_id' => $original->id, 'status' => 'sent']);
        $unchanged = $this->saveSchedule($frequency, ['revision' => $initial['revision']] + $fields);
        $this->artisan("drivehub:reports-$frequency")->assertSuccessful();
        $this->assertDatabaseCount('report_runs', 1);

        $this->travelTo('2026-12-04 07:59:00 Asia/Jakarta');
        $this->saveSchedule($frequency, ['revision' => $unchanged['revision'], 'send_time' => '08:00'] + $fields);
        $this->artisan("drivehub:reports-$frequency")->assertSuccessful();
        $this->assertDatabaseCount('report_runs', 1);
        $this->travelTo('2026-12-04 08:00:00 Asia/Jakarta');
        $this->artisan("drivehub:reports-$frequency")->assertSuccessful();
        $this->artisan("drivehub:reports-$frequency")->assertSuccessful();

        $updated = DB::table('report_runs')->latest('id')->first();
        $this->assertNotSame($original->file_path, $updated->file_path);
        $this->assertSame($original->period_start, $updated->period_start);
        $this->assertSame($original->period_end, $updated->period_end);
        $this->assertDatabaseCount('report_runs', 2);
        $this->assertDatabaseCount('report_deliveries', 2);
        $this->assertDatabaseHas('report_deliveries', ['report_run_id' => $updated->id, 'status' => 'sent', 'attempts' => 1]);
        $this->getJson(self::URL.'/deliveries')->assertOk()->assertJsonPaths([
            'data.deliveries.0.scheduled_time' => '08:00',
            'data.deliveries.0.status' => 'sent',
            'data.deliveries.1.scheduled_time' => '07:00',
            'data.deliveries.1.status' => 'sent',
        ]);
    }

    public function test_changing_send_time_cancels_a_previous_run_that_is_still_waiting(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-12-04 07:00:00 Asia/Jakarta');
        $this->actingAs(User::factory()->it()->create());
        $initial = $this->saveSchedule('daily');
        $reports = app(ScheduledAttendanceReport::class);
        $reports->prepareDue();
        $deliveryId = (int) $reports->pendingIds()->sole();

        $this->saveSchedule('daily', ['revision' => $initial['revision'], 'send_time' => '08:00']);
        $sender = $this->mock(ReportEmailSender::class);
        $sender->shouldNotReceive('send');
        $reports->deliver($deliveryId, $sender);
        $this->assertDatabaseHas('report_deliveries', ['id' => $deliveryId, 'status' => 'failed', 'attempts' => 0]);
        $this->assertTrue($reports->pendingIds()->isEmpty());

        $this->travelTo('2026-12-04 08:00:00 Asia/Jakarta');
        $reports->prepareDue();
        $this->assertNotSame($deliveryId, (int) $reports->pendingIds()->sole());
    }

    public function test_manual_test_uses_saved_recipient_and_its_own_run_when_schedule_is_disabled(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-12-04 07:00:00 Asia/Jakarta');
        $it = User::factory()->it()->create();
        $this->actingAs($it);
        $this->saveSchedule('daily', ['is_enabled' => false, 'recipients' => ['office@example.test', 'other@example.test']]);
        $this->configureSmtp();
        $this->expectAcceptedEmails(1, test: true);
        WorkSession::factory()->create(['service_date' => '2026-12-03']);

        $request = ['email' => 'office@example.test', 'request_id' => Str::uuid()->toString()];
        $this->postJson(self::URL.'/daily/test', ['email' => 'unregistered@example.test'] + $request)
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson(self::URL.'/daily/test', $request)->assertOk()->assertJsonPath('data.status', 'sent');
        $this->postJson(self::URL.'/daily/test', $request)->assertOk()->assertJsonPath('data.status', 'sent');

        $this->assertDatabaseCount('report_runs', 1);
        $this->assertDatabaseCount('report_deliveries', 1);
        $this->assertDatabaseHas('report_runs', ['requested_by_user_id' => $it->id, 'period_start' => '2026-12-03', 'period_end' => '2026-12-03']);
        $this->assertDatabaseHas('report_schedules', ['code' => 'DAILY', 'is_enabled' => false, 'last_dispatched_at' => null]);
        $this->getJson(self::URL.'/deliveries')->assertOk()->assertJsonPaths([
            'data.deliveries.0.email' => 'office@example.test',
            'data.deliveries.0.status' => 'sent',
            'data.deliveries.0.test' => true,
        ]);
    }

    public function test_manual_failure_is_visible_and_user_without_access_cannot_send_or_read_history(): void
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->ga()->create());
        $request = ['email' => 'office@example.test', 'request_id' => Str::uuid()->toString()];
        $this->postJson(self::URL.'/monthly/test', $request)->assertForbidden();
        $this->getJson(self::URL.'/deliveries')->assertForbidden();

        $this->actingAs(User::factory()->it()->create())->withSession(['drivehub.auth_role' => 'it']);
        $this->saveSchedule('monthly', ['day_of_month' => 1]);
        $this->postJson(self::URL.'/monthly/test', $request)->assertUnprocessable()->assertJsonPath('message', 'Server SMTP belum dikonfigurasi.');
        $this->configureSmtp();
        $transport = $this->mock(EsmtpTransport::class);
        $transport->shouldReceive('start')->once();
        $transport->shouldReceive('send')->once()->andThrow(new TransportException('Rejected', 550));
        $transport->shouldReceive('stop')->once();
        $this->mock(SmtpConnection::class)->shouldReceive('transport')->once()->andReturn($transport);
        $this->postJson(self::URL.'/monthly/test', $request)->assertOk()->assertJsonPaths([
            'data.status' => 'failed', 'data.error_message' => 'Server SMTP menolak pengiriman laporan.',
        ]);
        $this->getJson(self::URL.'/deliveries')->assertOk()->assertJsonPaths([
            'data.deliveries.0.frequency' => 'monthly', 'data.deliveries.0.status' => 'failed',
            'data.deliveries.0.attempts' => 1, 'data.deliveries.0.test' => true,
        ]);
    }

    public function test_deliveries_endpoint_supports_pagination_filtering_search_and_validation(): void
    {
        $it = User::factory()->it()->create();
        $ga = User::factory()->ga()->create();
        $this->getJson(self::URL.'/deliveries')->assertUnauthorized();

        $this->actingAs($it);
        $this->saveSchedule('daily', ['recipients' => ['ops@example.test']]);
        $this->saveSchedule('monthly', ['day_of_month' => 1, 'recipients' => ['finance@example.test']]);
        $dailyScheduleId = (int) DB::table('report_schedules')->where('code', 'DAILY')->value('id');
        $monthlyScheduleId = (int) DB::table('report_schedules')->where('code', 'MONTHLY')->value('id');

        for ($i = 1; $i <= 12; $i++) {
            $isMonthly = $i % 3 === 0;
            $status = match (true) {
                $i === 12 => 'failed',
                $i === 11 => 'pending',
                default => 'sent',
            };
            $runId = DB::table('report_runs')->insertGetId([
                'report_schedule_id' => $isMonthly ? $monthlyScheduleId : $dailyScheduleId,
                'generation_key' => Str::uuid()->toString(),
                'send_time_version' => 1,
                'report_type' => $isMonthly ? 'monthly' : 'daily',
                'period_start' => sprintf('2026-11-%02d', $i),
                'period_end' => sprintf('2026-11-%02d', $i),
                'timezone' => 'Asia/Jakarta',
                'snapshot_at' => '2026-12-01 00:00:00.000000',
                'status' => 'generated',
                'file_disk' => 'local',
                'file_path' => "reports/test-$i.xlsx",
                'row_count' => 1,
                'parameters' => json_encode(['scheduled_time' => '07:00'], JSON_THROW_ON_ERROR),
                'requested_by_user_id' => $i === 12 ? $it->id : null,
                'generated_at' => '2026-12-01 00:00:00.000000',
                'created_at' => '2026-12-01 00:00:00.000000',
                'updated_at' => '2026-12-01 00:00:00.000000',
            ]);
            DB::table('report_deliveries')->insert([
                'report_run_id' => $runId,
                'email' => $isMonthly ? "finance-$i@example.test" : "ops-$i@example.test",
                'status' => $status,
                'attempts' => $status === 'pending' ? 0 : 1,
                'queued_at' => sprintf('2026-12-01 00:%02d:00.000000', $i),
                'sent_at' => $status === 'sent' ? sprintf('2026-12-01 00:%02d:05.000000', $i) : null,
                'failed_at' => $status === 'failed' ? sprintf('2026-12-01 00:%02d:05.000000', $i) : null,
                'error_message' => $status === 'failed' ? 'SMTP 100% rejected recipient' : null,
                'created_at' => '2026-12-01 00:00:00.000000',
                'updated_at' => '2026-12-01 00:00:00.000000',
            ]);
        }

        // A run without a stored workbook file must remain excluded from delivery history.
        $noFileRunId = DB::table('report_runs')->insertGetId([
            'report_schedule_id' => $dailyScheduleId,
            'generation_key' => Str::uuid()->toString(),
            'send_time_version' => 1,
            'report_type' => 'daily',
            'period_start' => '2026-11-28',
            'period_end' => '2026-11-28',
            'timezone' => 'Asia/Jakarta',
            'snapshot_at' => '2026-12-01 00:00:00.000000',
            'status' => 'failed',
            'file_disk' => null,
            'file_path' => null,
            'row_count' => 0,
            'created_at' => '2026-12-01 00:00:00.000000',
            'updated_at' => '2026-12-01 00:00:00.000000',
        ]);
        DB::table('report_deliveries')->insert([
            'report_run_id' => $noFileRunId,
            'email' => 'hidden@example.test',
            'status' => 'failed',
            'attempts' => 1,
            'queued_at' => '2026-12-01 01:00:00.000000',
            'failed_at' => '2026-12-01 01:00:05.000000',
            'created_at' => '2026-12-01 01:00:00.000000',
            'updated_at' => '2026-12-01 01:00:00.000000',
        ]);

        $this->getJson(self::URL.'/deliveries')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(10, 'data.deliveries')
            ->assertJsonPaths([
                'data.deliveries.0.email' => 'finance-12@example.test',
                'data.deliveries.0.test' => true,
                'meta.total' => 12,
                'meta.unfiltered_total' => 12,
                'meta.current_page' => 1,
                'meta.per_page' => 10,
                'meta.last_page' => 2,
            ]);

        $this->getJson(self::URL.'/deliveries?page=2&per_page=10')
            ->assertOk()
            ->assertJsonCount(2, 'data.deliveries')
            ->assertJsonPaths([
                'data.deliveries.0.email' => 'ops-2@example.test',
                'data.deliveries.1.email' => 'ops-1@example.test',
                'meta.current_page' => 2,
            ]);

        $this->getJson(self::URL.'/deliveries?per_page=25')
            ->assertOk()
            ->assertJsonCount(12, 'data.deliveries')
            ->assertJsonPath('meta.last_page', 1);

        $this->getJson(self::URL.'/deliveries?frequency=monthly')
            ->assertOk()
            ->assertJsonCount(4, 'data.deliveries')
            ->assertJsonPaths(['meta.total' => 4, 'meta.unfiltered_total' => 12]);

        $this->getJson(self::URL.'/deliveries?status=failed')
            ->assertOk()
            ->assertJsonCount(1, 'data.deliveries')
            ->assertJsonPath('data.deliveries.0.email', 'finance-12@example.test');

        $this->getJson(self::URL.'/deliveries?q='.urlencode('100%'))
            ->assertOk()
            ->assertJsonCount(1, 'data.deliveries')
            ->assertJsonPath('data.deliveries.0.email', 'finance-12@example.test');

        $this->getJson(self::URL.'/deliveries?q=2026-11-05')
            ->assertOk()
            ->assertJsonCount(1, 'data.deliveries')
            ->assertJsonPath('data.deliveries.0.email', 'ops-5@example.test');

        $this->getJson(self::URL.'/deliveries?q=uji')
            ->assertOk()
            ->assertJsonCount(1, 'data.deliveries')
            ->assertJsonPath('data.deliveries.0.test', true);

        $this->getJson(self::URL.'/deliveries?frequency=weekly&status=unknown&per_page=15')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['frequency', 'status', 'per_page']);

        $this->flushSession();
        $this->actingAs($ga);
        $this->getJson(self::URL.'/deliveries')->assertForbidden();
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'settings.view']);
        $this->getJson(self::URL.'/deliveries')->assertOk()->assertJsonPath('meta.total', 12);
    }

    /** @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    private function saveSchedule(string $frequency, array $fields = []): array
    {
        $revision = $fields['revision'] ?? $this->getJson(self::URL)->assertOk()->json("data.schedules.$frequency.revision");

        return $this->putJson(self::URL.'/'.$frequency, $fields + [
            'send_time' => '07:00', 'revision' => $revision, 'is_enabled' => true, 'recipients' => ['office@example.test'],
        ])->assertOk()->json('data');
    }

    private function configureSmtp(): void
    {
        DB::table('smtp_settings')->where('id', 1)->update(['host' => 'smtp.example.test', 'from_address' => 'drivehub@example.test']);
    }

    private function expectAcceptedEmails(int $count, bool $test = false): void
    {
        $transport = $this->mock(EsmtpTransport::class);
        $transport->shouldReceive('start')->times($count);
        $transport->shouldReceive('stop')->times($count);
        $transport->shouldReceive('send')->times($count)->andReturnUsing(function (Email $email, ?Envelope $envelope) use ($test): SentMessage {
            $this->assertSame($test, str_starts_with($email->getSubject(), '[Uji] '));
            $this->assertSame('office@example.test', $email->getTo()[0]->getAddress());
            $this->assertStringEndsWith('.xlsx', $email->getAttachments()[0]->getFilename());

            return new SentMessage($email, $envelope ?? Envelope::create($email));
        });
        $this->mock(SmtpConnection::class)->shouldReceive('transport')->times($count)->andReturn($transport);
    }
}
