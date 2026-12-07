<?php

namespace Tests\Feature;

use App\Jobs\SendDailyAttendanceReport;
use App\Models\User;
use App\Models\WorkSession;
use App\ReportEmailSender;
use App\ScheduledAttendanceReport;
use App\SmtpConnection;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mime\Email;
use Tests\TestCase;
use ZipArchive;

class DailyAttendanceReportTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
        $this->travelTo('2026-12-04 07:05:00 Asia/Jakarta');
    }

    public function test_daily_schedule_queues_yesterdays_xlsx_once_and_leaves_monthly_alone(): void
    {
        Queue::fake([SendDailyAttendanceReport::class]);
        Storage::fake('local');
        $this->configureSmtp();
        $this->schedule('daily', ['office@example.test', 'it@example.test']);
        $this->schedule('monthly', ['monthly@example.test']);
        $this->completedSession();
        WorkSession::factory()->create([
            'service_date' => '2026-12-03',
            'recognized_start_at' => CarbonImmutable::parse('2026-12-03 01:30:00', 'UTC'),
        ]);
        WorkSession::factory()->create();

        $this->travelTo('2026-12-04 06:59:00 Asia/Jakarta');
        $this->artisan('drivehub:reports-daily')->assertSuccessful();
        $this->assertDatabaseCount('report_runs', 0);
        $this->travelTo('2026-12-04 07:05:00 Asia/Jakarta');
        $this->artisan('drivehub:reports-daily')->assertSuccessful();
        $this->artisan('drivehub:reports-daily')->assertSuccessful();

        $run = DB::table('report_runs')->sole();
        $this->assertSame('2026-12-03', $run->period_start);
        $this->assertSame($run->period_start, $run->period_end);
        $this->assertSame(2, $run->row_count);
        $this->assertDatabaseCount('report_deliveries', 2);
        $this->assertDatabaseMissing('report_deliveries', ['email' => 'monthly@example.test']);
        Queue::assertPushedTimes(SendDailyAttendanceReport::class, 2);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path($run->file_path)));
        try {
            $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
            $this->assertStringContainsString('Jam masuk (WIB)', $sheet);
            $this->assertStringNotContainsString('Latitude', $sheet);
            $this->assertStringContainsString('2026-12-03', $sheet);
            $this->assertStringNotContainsString('2026-12-04', $sheet);
        } finally {
            $zip->close();
        }
    }

    public function test_delivery_sends_the_frozen_workbook_as_a_multipart_email_only_once(): void
    {
        Storage::fake('local');
        $this->configureSmtp();
        $this->schedule('daily', ['office@example.test']);
        $this->completedSession();
        $reports = app(ScheduledAttendanceReport::class);
        $reports->prepareDue();
        $id = DB::table('report_deliveries')->sole()->id;
        $run = DB::table('report_runs')->sole();
        DB::table('work_sessions')->update(['recognized_duration_minutes' => 700]);
        $transport = $this->mock(EsmtpTransport::class);
        $transport->shouldReceive('start')->once();
        $transport->shouldReceive('stop')->once();
        $transport->shouldReceive('send')->once()->andReturnUsing(function (Email $email, ?Envelope $envelope) use ($run): SentMessage {
            $this->assertStringContainsString('3 Desember 2026', $email->getSubject());
            $this->assertStringContainsString('8 jam 22 menit', $email->getHtmlBody());
            $this->assertStringContainsString('8 jam 22 menit', $email->getTextBody());
            $this->assertSame('office@example.test', $email->getTo()[0]->getAddress());
            $this->assertSame('drivehub@example.test', $email->getFrom()[0]->getAddress());
            $attachment = $email->getAttachments()[0];
            $this->assertSame(basename($run->file_path), $attachment->getFilename());
            $this->assertSame(Storage::disk('local')->get($run->file_path), $attachment->getBody());

            return new SentMessage($email, $envelope ?? Envelope::create($email));
        });
        $this->mock(SmtpConnection::class)->shouldReceive('transport')->once()->andReturn($transport);
        $sender = app(ReportEmailSender::class);

        $reports->deliver((int) $id, $sender);
        $reports->deliver((int) $id, $sender);

        $this->assertDatabaseHas('report_deliveries', ['id' => $id, 'status' => 'sent', 'attempts' => 1]);
    }

    public function test_only_retryable_failures_and_still_registered_recipients_are_retried(): void
    {
        Storage::fake('local');
        $this->schedule('daily', ['removed@example.test', 'retry@example.test']);
        $reports = app(ScheduledAttendanceReport::class);
        $reports->prepareDue();
        $removed = DB::table('report_deliveries')->where('email', 'removed@example.test')->sole();
        $retry = DB::table('report_deliveries')->where('email', 'retry@example.test')->sole();
        DB::table('report_schedule_recipients')->where('report_recipient_id', $removed->report_recipient_id)->delete();
        $sender = $this->mock(ReportEmailSender::class);
        $sender->shouldReceive('send')->once()->andReturn(['error' => 'Koneksi SMTP gagal.', 'retryable' => true, 'message_id' => null]);
        $sender->shouldReceive('send')->once()->andReturn(['error' => 'Status penerimaan tidak diketahui.', 'retryable' => false, 'message_id' => null]);

        $reports->deliver((int) $removed->id, $sender);
        $reports->deliver((int) $retry->id, $sender);
        $this->assertTrue($reports->pendingIds()->isEmpty());
        $this->travel(5)->minutes();
        $reports->deliver((int) $retry->id, $sender);
        $this->travel(5)->minutes();

        $this->assertDatabaseHas('report_deliveries', ['id' => $removed->id, 'status' => 'failed', 'attempts' => 0]);
        $this->assertDatabaseHas('report_deliveries', ['id' => $retry->id, 'status' => 'failed', 'attempts' => 2]);
        $this->assertTrue($reports->pendingIds()->isEmpty());
    }

    public function test_email_preview_renders_yesterdays_summary_without_creating_a_send(): void
    {
        $this->completedSession();
        $url = '/admin/ga/report-schedules/daily/preview';
        $this->actingAs(User::factory()->ga()->create());
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'settings.view']);
        $this->get($url)->assertForbidden();
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'reports.view']);

        $this->get($url)->assertOk()->assertSee('Kamis, 3 Desember 2026')->assertSee('8 jam 22 menit')
            ->assertSee('AST-DriveHub-harian-2026-12-03-2026-12-03.xlsx');
        $this->assertDatabaseCount('report_runs', 0);
    }

    private function completedSession(): void
    {
        $start = CarbonImmutable::parse('2026-12-03 01:00:00', 'UTC');
        WorkSession::factory()->create([
            'service_date' => '2026-12-03', 'recognized_start_at' => $start,
            'recognized_end_at' => $start->addMinutes(502), 'recognized_duration_minutes' => 502,
        ]);
    }

    /** @param list<string> $emails */
    private function schedule(string $frequency, array $emails): void
    {
        $id = DB::table('report_schedules')->insertGetId([
            'code' => strtoupper($frequency), 'name' => $frequency, 'frequency' => $frequency, 'send_time' => '07:00:00',
            'day_of_month' => $frequency === 'monthly' ? 1 : null, 'is_enabled' => true,
        ]);
        foreach ($emails as $email) {
            $recipientId = DB::table('report_recipients')->insertGetId(['email' => $email]);
            DB::table('report_schedule_recipients')->insert(['report_schedule_id' => $id, 'report_recipient_id' => $recipientId]);
        }
    }

    private function configureSmtp(): void
    {
        DB::table('smtp_settings')->where('id', 1)->update(['host' => 'smtp.example.test', 'from_address' => 'drivehub@example.test']);
    }
}
