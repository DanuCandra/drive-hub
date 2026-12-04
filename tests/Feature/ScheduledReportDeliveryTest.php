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
    #[TestWith(['monthly', ['period_mode' => 'custom', 'period_from_month' => '2026-11', 'period_to_month' => '2026-11', 'send_on_date' => '2026-12-04']])]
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
