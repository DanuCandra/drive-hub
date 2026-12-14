<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\File;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;
use RuntimeException;
use Throwable;

class ScheduledAttendanceReport
{
    private const int MAX_ATTEMPTS = 3;

    public function __construct(private AttendanceReport $reports) {}

    public function prepareDue(string $frequency = 'daily'): void
    {
        DB::transaction(function () use ($frequency): void {
            $schedule = DB::table('report_schedules')->where('code', strtoupper($frequency))->where('is_enabled', true)->lockForUpdate()->first();
            if (! $schedule) {
                return;
            }
            $now = CarbonImmutable::now($schedule->timezone);
            $monthly = $frequency === 'monthly';
            $isDue = $monthly
                ? MonthlyReportPeriod::isDue($now, $schedule)
                : $now->format('H:i') >= substr($schedule->send_time, 0, 5);
            if (! $isDue) {
                return;
            }
            [$from, $to] = $this->range($now, $schedule);
            if ($to >= $now->toDateString()) {
                return;
            }
            $period = $monthly ? "$from:$to" : $from;
            $version = (int) $schedule->send_time_version;
            $identity = "ast-drivehub:scheduled-$frequency:$schedule->id:$period";
            $key = Uuid::uuid5(Uuid::NAMESPACE_URL, $version === 0 ? $identity : "$identity:time-$version")->toString();
            if (DB::table('report_runs')->where('generation_key', $key)->exists()) {
                return;
            }
            $recipients = $this->recipients((int) $schedule->id)->get();
            if ($recipients->isEmpty()) {
                return;
            }

            $this->storeRun($schedule, $now, $from, $to, $key, $recipients);
            DB::table('report_schedules')->where('id', $schedule->id)->update(['last_dispatched_at' => now('UTC')->format('Y-m-d H:i:s.u')]);

            AuditRecorder::record(
                action: 'report_schedule.dispatched',
                actorRole: 'system',
                subjectType: 'report_schedule',
                subjectId: (int) $schedule->id,
                afterValues: [
                    'frequency' => $monthly ? 'Bulanan' : 'Harian',
                    'period_start' => $from,
                    'period_end' => $to,
                    'recipients' => $recipients->pluck('email')->map(fn (string $email): string => mb_strtolower($email))->values()->all(),
                ],
            );
        }, 3);
    }

    public function prepareTest(string $frequency, string $email, string $requestId, int $userId): int
    {
        return DB::transaction(function () use ($frequency, $email, $requestId, $userId): int {
            $schedule = DB::table('report_schedules')->where('code', strtoupper($frequency))->lockForUpdate()->first();
            $recipients = $schedule ? $this->recipients((int) $schedule->id)->where('r.email', mb_strtolower($email))->get() : collect();
            if ($recipients->isEmpty()) {
                throw ValidationException::withMessages(['email' => 'Pilih email dari daftar penerima yang tersimpan.']);
            }
            $key = Uuid::uuid5(Uuid::NAMESPACE_URL, "ast-drivehub:test-report:$schedule->id:$userId:".strtolower($requestId))->toString();
            $runId = DB::table('report_runs')->where('generation_key', $key)->value('id');
            if ($runId === null) {
                $now = CarbonImmutable::now($schedule->timezone);
                [$from, $to] = $this->range($now, $schedule);
                $runId = $this->storeRun($schedule, $now, $from, $to, $key, $recipients, $userId);
            }
            $delivery = DB::table('report_deliveries')->where('report_run_id', $runId)->sole();
            abort_unless(strcasecmp($delivery->email, $email) === 0, 409, 'Email tujuan berubah. Buka kembali form kirim uji.');

            return (int) $delivery->id;
        }, 3);
    }

    public function cancelPendingForScheduleChange(int $scheduleId, string $time): void
    {
        DB::table('report_deliveries')->where('status', 'pending')->whereIn('report_run_id', DB::table('report_runs')
            ->where('report_schedule_id', $scheduleId)->whereNull('requested_by_user_id')->select('id'))
            ->update([
                'status' => 'failed', 'failed_at' => $time, 'updated_at' => $time,
                'error_message' => 'Jadwal diubah sebelum pengiriman ini selesai.',
            ]);
    }

    /** @return array{string, string} */
    private function range(CarbonImmutable $now, object $schedule): array
    {
        $yesterday = $now->subDay()->toDateString();

        return $schedule->frequency === 'monthly' ? MonthlyReportPeriod::range($now, $schedule) : [$yesterday, $yesterday];
    }

    private function recipients(int $scheduleId): Builder
    {
        return DB::table('report_schedule_recipients as sr')->join('report_recipients as r', 'r.id', '=', 'sr.report_recipient_id')
            ->where('sr.report_schedule_id', $scheduleId)->orderBy('r.id')->select(['r.id', 'r.name', 'r.email']);
    }

    /** @param Collection<int, object> $recipients */
    private function storeRun(object $schedule, CarbonImmutable $now, string $from, string $to, string $key, Collection $recipients, ?int $requestedBy = null): int
    {
        $file = $schedule->frequency === 'monthly'
            ? $this->reports->monthlyWorkbook($from, $to)
            : $this->reports->workbook('daily', ['date_from' => $from, 'date_to' => $to]);
        try {
            $path = Storage::disk('local')->putFileAs('attendance-reports/'.$key, new File($file['path']), $file['filename']);
            if ($path === false) {
                throw new RuntimeException('Lampiran laporan absensi gagal disimpan.');
            }
        } finally {
            unlink($file['path']);
        }
        $time = now('UTC')->format('Y-m-d H:i:s.u');
        $runId = (int) DB::table('report_runs')->insertGetId([
            'report_schedule_id' => $schedule->id, 'generation_key' => $key, 'report_type' => $schedule->frequency,
            'period_start' => $from, 'period_end' => $to, 'timezone' => $schedule->timezone,
            'send_time_version' => $schedule->send_time_version, 'requested_by_user_id' => $requestedBy,
            'status' => 'generated', 'file_disk' => 'local', 'file_path' => $path, 'row_count' => $file['summary']['total'],
            'snapshot_at' => $now->utc()->format('Y-m-d H:i:s.u'), 'generated_at' => $time,
            'parameters' => json_encode(['summary' => $file['summary'], 'scheduled_time' => $requestedBy === null ? substr($schedule->send_time, 0, 5) : null], JSON_THROW_ON_ERROR),
            'created_at' => $time, 'updated_at' => $time,
        ]);
        DB::table('report_deliveries')->insert($recipients->map(fn (object $recipient): array => [
            'report_run_id' => $runId, 'report_recipient_id' => $recipient->id, 'email' => $recipient->email,
            'recipient_name' => $recipient->name, 'status' => 'pending', 'queued_at' => $time, 'created_at' => $time, 'updated_at' => $time,
        ])->all());

        return $runId;
    }

    /** @return Collection<int, int|string> */
    public function pendingIds(string $frequency = 'daily'): Collection
    {
        return $this->pendingDeliveries()->where('r.report_type', $frequency)->orderBy('d.id')->pluck('d.id');
    }

    public function expireUnconfirmedDeliveries(string $frequency = 'daily'): void
    {
        $now = now('UTC');
        DB::table('report_deliveries')->where('status', 'sending')
            ->where('updated_at', '<=', $now->copy()->subMinutes(15)->format('Y-m-d H:i:s.u'))
            ->whereIn('report_run_id', DB::table('report_runs')->where('report_type', $frequency)->select('id'))
            ->update([
                'status' => 'failed', 'failed_at' => $now->format('Y-m-d H:i:s.u'), 'updated_at' => $now->format('Y-m-d H:i:s.u'),
                'error_message' => 'Status penerimaan SMTP tidak dapat dipastikan. Periksa server email.',
            ]);
    }

    public function deliver(int $id, ReportEmailSender $sender): void
    {
        $delivery = DB::transaction(function () use ($id): ?object {
            $delivery = $this->pendingDeliveries()->where('d.id', $id)->lockForUpdate()
                ->first(['d.*', 'r.report_schedule_id', 'r.file_path', 'r.report_type', 'r.period_start', 'r.period_end', 'r.parameters', 'r.requested_by_user_id']);
            if (! $delivery) {
                return null;
            }

            $row = DB::table('report_deliveries')->where('id', $id)->where('status', 'pending');
            if (! DB::table('report_schedule_recipients')->where('report_schedule_id', $delivery->report_schedule_id)
                ->where('report_recipient_id', $delivery->report_recipient_id)->exists()) {
                $row->update(['status' => 'failed', 'error_message' => 'Penerima tidak lagi terdaftar.', 'failed_at' => now('UTC')->format('Y-m-d H:i:s.u')]);

                return null;
            }

            return $row->update(['status' => 'sending', 'attempts' => ++$delivery->attempts, 'updated_at' => now('UTC')->format('Y-m-d H:i:s.u')]) === 1
                ? $delivery : null;
        }, 3);
        if (! $delivery) {
            return;
        }

        try {
            $result = $sender->send($delivery);
        } catch (Throwable $exception) {
            Log::error('Laporan absensi gagal diproses.', ['delivery_id' => $id, 'exception_type' => $exception::class]);
            $result = ['message_id' => null, 'error' => 'Pengiriman laporan gagal diproses.', 'retryable' => false];
        }
        $time = now('UTC')->format('Y-m-d H:i:s.u');
        $sent = $result['error'] === null;
        $retry = $result['retryable'] && $delivery->attempts < self::MAX_ATTEMPTS;
        DB::table('report_deliveries')->where('id', $id)->where('status', 'sending')->update([
            'status' => $sent ? 'sent' : ($retry ? 'pending' : 'failed'),
            'sent_at' => $sent ? $time : null, 'failed_at' => $sent ? null : $time,
            'provider_message_id' => $result['message_id'], 'error_message' => $result['error'], 'updated_at' => $time,
        ]);
    }

    private function pendingDeliveries(): Builder
    {
        return DB::table('report_deliveries as d')->join('report_runs as r', 'r.id', '=', 'd.report_run_id')
            ->join('report_schedules as s', 's.id', '=', 'r.report_schedule_id')
            ->whereIn('s.code', ['DAILY', 'MONTHLY'])->whereColumn('s.frequency', 'r.report_type')
            ->where(fn (Builder $query): Builder => $query->whereNotNull('r.requested_by_user_id')
                ->orWhere(fn (Builder $automatic): Builder => $automatic->where('s.is_enabled', true)->whereColumn('s.send_time_version', 'r.send_time_version')))
            ->where('r.status', 'generated')->where('r.file_disk', 'local')->whereNotNull('r.file_path')
            ->where('d.status', 'pending')->where('d.attempts', '<', self::MAX_ATTEMPTS)
            ->where(fn (Builder $query): Builder => $query->whereNull('d.failed_at')->orWhere('d.failed_at', '<=', now('UTC')->subMinutes(5)->format('Y-m-d H:i:s.u')));
    }
}
