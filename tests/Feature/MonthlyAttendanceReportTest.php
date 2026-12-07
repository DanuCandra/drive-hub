<?php

namespace Tests\Feature;

use App\Jobs\SendAttendanceReport;
use App\Models\Driver;
use App\Models\User;
use App\Models\WorkSession;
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

class MonthlyAttendanceReportTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string SCHEDULE_URL = '/api/v1/admin/settings/report-schedules';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    public function test_saved_range_is_sent_once_with_daily_rows_and_totals_per_driver_and_month(): void
    {
        Queue::fake([SendAttendanceReport::class]);
        Storage::fake('local');
        $this->travelTo('2026-12-08 08:29:00 Asia/Jakarta');
        $this->actingAs(User::factory()->it()->create());
        $schedule = $this->customSchedule();
        $this->putJson(self::SCHEDULE_URL.'/monthly', $schedule)->assertOk()->assertJsonPaths([
            'data.period_start' => '2026-10-15',
            'data.period_end' => '2026-11-25',
            'data.send_on_date' => '2026-12-08',
        ]);
        DB::table('smtp_settings')->where('id', 1)->update(['host' => 'smtp.example.test', 'from_address' => 'drivehub@example.test']);
        $first = Driver::factory()->for(User::factory()->driver()->state(['name' => 'Ari / AST', 'nik' => '0001']))->create();
        $second = Driver::factory()->for(User::factory()->driver()->state(['name' => 'Budi', 'nik' => '0002']))->create();
        foreach (['2026-10-01' => 200, '2026-10-15' => 900, '2026-10-31' => 900, '2026-11-25' => 480, '2026-11-30' => 700] as $date => $minutes) {
            $this->completedSession($first, $date, $minutes);
        }
        $this->completedSession($second, '2026-11-01', 420);
        WorkSession::factory()->for($second)->create(['service_date' => '2026-11-02']);

        $this->artisan('drivehub:reports-monthly')->assertSuccessful();
        $this->assertDatabaseCount('report_runs', 0);
        $this->travel(1)->minute();
        $this->artisan('drivehub:reports-monthly')->assertSuccessful();

        $run = DB::table('report_runs')->sole();
        $this->assertSame('monthly', $run->report_type);
        $this->assertSame('2026-10-15', $run->period_start);
        $this->assertSame('2026-11-25', $run->period_end);
        $this->assertSame(5, $run->row_count);
        $this->assertDatabaseCount('report_deliveries', 1);
        Queue::assertPushedTimes(SendAttendanceReport::class, 1);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open(Storage::disk('local')->path($run->file_path)));
        try {
            $overview = $zip->getFromName('xl/worksheets/sheet1.xml');
            $ari = $zip->getFromName('xl/worksheets/sheet2.xml');
            $budi = $zip->getFromName('xl/worksheets/sheet3.xml');
            $this->assertStringContainsString('name="1 - Ari   AST"', $zip->getFromName('xl/workbook.xml'));
            $this->assertStringContainsString('0001', $overview);
            $this->assertStringContainsString('0002', $overview);
            $this->assertStringContainsString('Total 2026-10', $ari);
            $this->assertStringContainsString('<c r="H5" s="2"><v>1.25</v></c>', $ari);
            $this->assertStringContainsString('Total 2026-11', $ari);
            $this->assertStringContainsString('Total periode', $ari);
            $this->assertStringNotContainsString('2026-10-01', $ari);
            $this->assertStringNotContainsString('2026-11-30', $ari);
            $this->assertStringNotContainsString('0002', $ari);
            $this->assertStringContainsString('2026-11-02', $budi);
            $this->assertStringNotContainsString('0001', $budi);
            $this->assertStringContainsString('formatCode="[h]:mm"', $zip->getFromName('xl/styles.xml'));
        } finally {
            $zip->close();
        }

        $transport = $this->mock(EsmtpTransport::class);
        $transport->shouldReceive('start')->once();
        $transport->shouldReceive('stop')->once();
        $transport->shouldReceive('send')->once()->andReturnUsing(function (Email $email, ?Envelope $envelope) use ($run): SentMessage {
            $this->assertSame('Laporan Bulanan Absensi Driver | 15 Oktober – 25 November 2026', $email->getSubject());
            $this->assertStringContainsString('45 jam 0 menit', $email->getHtmlBody());
            $this->assertStringContainsString('Driver tercatat 2', $email->getTextBody());
            $this->assertSame('ga@example.test', $email->getTo()[0]->getAddress());
            $this->assertSame(Storage::disk('local')->get($run->file_path), $email->getAttachments()[0]->getBody());

            return new SentMessage($email, $envelope ?? Envelope::create($email));
        });
        $this->mock(SmtpConnection::class)->shouldReceive('transport')->once()->andReturn($transport);
        $delivery = DB::table('report_deliveries')->sole();
        $this->app->call([new SendAttendanceReport((int) $delivery->id), 'handle']);
        $this->assertDatabaseHas('report_deliveries', ['id' => $delivery->id, 'status' => 'sent', 'attempts' => 1]);
        $this->travelTo('2027-01-08 08:30:00 Asia/Jakarta');
        $this->artisan('drivehub:reports-monthly')->assertSuccessful();
        $this->assertDatabaseCount('report_runs', 1);
        Queue::assertPushedTimes(SendAttendanceReport::class, 1);
    }

    public function test_recurring_day_31_uses_last_day_of_shorter_month_and_previous_calendar_month(): void
    {
        Storage::fake('local');
        $this->travelTo('2026-02-27 09:00:00 Asia/Jakarta');
        $this->actingAs(User::factory()->it()->create());
        $schedule = $this->customSchedule();
        $this->putJson(self::SCHEDULE_URL.'/monthly', [
            'period_mode' => 'previous', 'day_of_month' => 31,
            ...array_intersect_key($schedule, array_flip(['send_time', 'is_enabled', 'recipients', 'revision'])),
        ])->assertOk();
        $reports = app(ScheduledAttendanceReport::class);
        $reports->prepareDue('monthly');
        $this->assertDatabaseCount('report_runs', 0);

        $this->travelTo('2026-02-28 08:30:00 Asia/Jakarta');
        $reports->prepareDue('monthly');
        $this->assertDatabaseHas('report_runs', ['period_start' => '2026-01-01', 'period_end' => '2026-01-31']);
        $this->travelTo('2026-03-31 08:30:00 Asia/Jakarta');
        $reports->prepareDue('monthly');
        $this->assertDatabaseHas('report_runs', ['period_start' => '2026-02-01', 'period_end' => '2026-02-28']);
    }

    public function test_range_and_date_are_validated_and_attachment_can_be_downloaded_without_sending(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $schedule = $this->customSchedule();
        $this->putJson(self::SCHEDULE_URL.'/monthly', ['period_end' => '2026-09-01'] + $schedule)
            ->assertUnprocessable()->assertJsonValidationErrors('period_end');
        $this->putJson(self::SCHEDULE_URL.'/monthly', ['send_on_date' => '2026-11-25'] + $schedule)
            ->assertUnprocessable()->assertJsonValidationErrors('send_on_date');
        $this->putJson(self::SCHEDULE_URL.'/monthly', $schedule)->assertOk();
        $this->get('/admin/it/report-schedules/monthly/preview')->assertOk()
            ->assertSee('15 Oktober – 25 November 2026')->assertSee('Lampiran Excel');
        $response = $this->get('/admin/it/report-schedules/monthly/workbook')
            ->assertOk()->assertDownload('AST-DriveHub-bulanan-2026-10-15-2026-11-25.xlsx');
        unlink($response->baseResponse->getFile()->getPathname());
        $this->assertDatabaseCount('report_runs', 0);

        $this->actingAs(User::factory()->ga()->create())->withSession(['drivehub.auth_role' => 'ga']);
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'settings.view']);
        $this->get('/admin/ga/report-schedules/monthly/workbook')->assertForbidden();
    }

    /** @return array<string, mixed> */
    private function customSchedule(): array
    {
        $initial = $this->getJson(self::SCHEDULE_URL)->assertOk();

        return [
            'period_mode' => 'custom', 'period_start' => '2026-10-15', 'period_end' => '2026-11-25',
            'send_on_date' => '2026-12-08', 'send_time' => '08:30',
            'revision' => $initial->json('data.schedules.monthly.revision'),
            'is_enabled' => true, 'recipients' => ['ga@example.test'],
        ];
    }

    private function completedSession(Driver $driver, string $date, int $minutes): void
    {
        $start = CarbonImmutable::parse("$date 01:00:00", 'UTC');
        WorkSession::factory()->for($driver)->create([
            'service_date' => $date, 'recognized_start_at' => $start,
            'recognized_end_at' => $start->addMinutes($minutes), 'recognized_duration_minutes' => $minutes,
        ]);
    }
}
