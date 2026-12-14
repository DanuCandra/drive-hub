<?php

namespace App\Http\Controllers\Api\V1;

use App\AdminPermissions;
use App\AuditRecorder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListReportDeliveriesRequest;
use App\Http\Requests\Api\V1\SaveReportScheduleRequest;
use App\Http\Requests\Api\V1\SendReportTestRequest;
use App\Models\AuditLog;
use App\ReportEmailSender;
use App\ScheduledAttendanceReport;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ReportScheduleController extends Controller
{
    private const array NAMES = ['daily' => 'Laporan Harian', 'monthly' => 'Laporan Bulanan'];

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('settings.view'), 403, 'Akses tidak diizinkan.');
        $schedules = DB::table('report_schedules')->whereIn('code', ['DAILY', 'MONTHLY'])->get()->keyBy('frequency');

        return $this->response([
            'can_edit' => $request->user()->can('settings.edit'),
            'recipient_options' => DB::table('report_recipients')->orderBy('email')->pluck('email')->all(),
            'schedules' => collect(array_keys(self::NAMES))->mapWithKeys(function (string $frequency) use ($request, $schedules): array {
                $group = AdminPermissions::reportGroup($frequency);

                return [$frequency => $this->data($frequency, $schedules->get($frequency)) + [
                    'can_send_test' => $request->user()->can(['settings.test', "$group.view", "$group.export"]),
                ]];
            }),
        ]);
    }

    public function update(SaveReportScheduleRequest $request, string $frequency, ScheduledAttendanceReport $reports): JsonResponse
    {
        $saved = DB::transaction(function () use ($request, $frequency, $reports): array {
            $input = $request->validated();
            $schedule = DB::table('report_schedules')->where('code', strtoupper($frequency))->lockForUpdate()->first();
            $before = $this->data($frequency, $schedule);
            abort_unless(hash_equals($before['revision'], $input['revision']), 409, 'Jadwal sudah diubah. Muat ulang sebelum menyimpan.');
            $emails = array_map(mb_strtolower(...), $input['recipients']);
            sort($emails);
            $time = now('UTC')->format('Y-m-d H:i:s.u');
            $custom = ($input['period_mode'] ?? null) === 'custom';
            $values = [
                'send_time' => $input['send_time'].':00', 'timezone' => 'Asia/Jakarta',
                'day_of_month' => $custom ? (int) substr($input['send_on_date'], 8, 2) : ($input['day_of_month'] ?? null),
                'is_enabled' => $request->boolean('is_enabled'), 'updated_at' => $time,
                'updated_by_user_id' => $request->user()->id,
            ];
            if ($frequency === 'monthly') {
                $values['period_start'] = $custom ? $input['period_start'] : null;
                $values['period_end'] = $custom ? $input['period_end'] : null;
                $values['send_on_date'] = $custom ? $input['send_on_date'] : null;
            }
            if ($schedule) {
                $scheduleId = (int) $schedule->id;
                $timing = array_intersect_key($values, array_flip(['day_of_month', 'period_start', 'period_end', 'send_on_date']))
                    + ['send_time' => $input['send_time']];
                if (array_intersect_key($before, $timing) != $timing) {
                    $values['send_time_version'] = (int) $schedule->send_time_version + 1;
                    $reports->cancelPendingForScheduleChange($scheduleId, $time);
                }
                DB::table('report_schedules')->where('id', $scheduleId)->update($values);
            } else {
                $scheduleId = (int) DB::table('report_schedules')->insertGetId($values + [
                    'code' => strtoupper($frequency), 'name' => self::NAMES[$frequency], 'frequency' => $frequency,
                    'created_at' => $time, 'created_by_user_id' => $request->user()->id,
                ]);
            }

            $links = DB::table('report_schedule_recipients')->where('report_schedule_id', $scheduleId);
            $registered = DB::table('report_recipients')->whereIn('email', $emails)->orderBy('email')->lockForUpdate()
                ->pluck('id', 'email')->mapWithKeys(fn ($id, string $email): array => [mb_strtolower($email) => $id]);
            $recipientIds = [];
            foreach ($emails as $email) {
                $recipientIds[] = (int) ($registered->get($email) ?? DB::table('report_recipients')->insertGetId([
                    'email' => $email, 'created_at' => $time, 'updated_at' => $time,
                ]));
            }
            $linked = (clone $links)->pluck('report_recipient_id')->map(fn ($id): int => (int) $id)->all();
            (clone $links)->whereNotIn('report_recipient_id', $recipientIds)->delete();
            foreach (array_diff($recipientIds, $linked) as $recipientId) {
                DB::table('report_schedule_recipients')->insert(['report_schedule_id' => $scheduleId, 'report_recipient_id' => $recipientId]);
            }

            $after = $this->data($frequency, DB::table('report_schedules')->find($scheduleId));
            unset($before['revision']);
            $auditAfter = $after;
            unset($auditAfter['revision']);
            AuditRecorder::record(
                action: 'report_schedule.updated',
                request: $request,
                actor: $request->user(),
                subjectType: 'report_schedule',
                subjectId: $scheduleId,
                beforeValues: $before,
                afterValues: $auditAfter,
            );

            return $after;
        }, 3);

        return $this->response($saved);
    }

    public function sendTest(SendReportTestRequest $request, string $frequency, ScheduledAttendanceReport $reports, ReportEmailSender $sender): JsonResponse
    {
        abort_unless($sender->configured(), 422, 'Server SMTP belum dikonfigurasi.');
        $input = $request->validated();
        $id = $reports->prepareTest($frequency, $input['email'], $input['request_id'], (int) $request->user()->id);
        $reports->deliver($id, $sender);
        $delivery = DB::table('report_deliveries as d')
            ->join('report_runs as r', 'r.id', '=', 'd.report_run_id')
            ->where('d.id', $id)
            ->sole(['d.email', 'd.status', 'd.error_message', 'r.period_start', 'r.period_end']);

        $alreadyAudited = AuditLog::query()
            ->where('action', 'report_schedule.tested')
            ->where('subject_type', 'report_delivery')
            ->where('subject_id', $id)
            ->exists();

        if (! $alreadyAudited) {
            AuditRecorder::record(
                action: 'report_schedule.tested',
                request: $request,
                actor: $request->user(),
                subjectType: 'report_delivery',
                subjectId: $id,
                afterValues: array_filter([
                    'frequency' => $frequency === 'monthly' ? 'Bulanan' : 'Harian',
                    'email' => mb_strtolower((string) $delivery->email),
                    'period_start' => substr((string) $delivery->period_start, 0, 10),
                    'period_end' => substr((string) $delivery->period_end, 0, 10),
                    'status' => match ($delivery->status) {
                        'sent' => 'Terkirim',
                        'failed' => 'Gagal',
                        'sending' => 'Mengirim',
                        default => 'Menunggu',
                    },
                    'error_message' => $delivery->error_message,
                ], static fn (mixed $value): bool => $value !== null),
            );
        }

        return $this->response(['status' => $delivery->status, 'error_message' => $delivery->error_message]);
    }

    public function deliveries(ListReportDeliveriesRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $baseQuery = DB::table('report_deliveries as d')
            ->join('report_runs as r', 'r.id', '=', 'd.report_run_id')
            ->join('report_schedules as s', 's.id', '=', 'r.report_schedule_id')
            ->whereIn('s.code', ['DAILY', 'MONTHLY'])
            ->whereNotNull('r.file_path');

        $unfilteredTotal = (clone $baseQuery)->count();
        $query = clone $baseQuery;

        if (isset($filters['frequency'])) {
            $query->where('r.report_type', $filters['frequency']);
        }
        if (isset($filters['status'])) {
            $query->where('d.status', $filters['status']);
        }
        $keyword = trim($filters['q'] ?? '');
        if ($keyword !== '') {
            $term = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $keyword).'%';
            $query->where(function (Builder $search) use ($term, $keyword): void {
                $search->whereRaw("d.email LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("d.error_message LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("CAST(r.period_start AS VARCHAR(10)) LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("CAST(r.period_end AS VARCHAR(10)) LIKE ? ESCAPE '!'", [$term]);

                $lower = mb_strtolower($keyword);
                if (mb_strlen($lower) >= 3) {
                    if (Str::startsWith('harian', $lower)) {
                        $search->orWhere('r.report_type', 'daily');
                    }
                    if (Str::startsWith('bulanan', $lower)) {
                        $search->orWhere('r.report_type', 'monthly');
                    }
                    if (Str::startsWith('uji', $lower)) {
                        $search->orWhereNotNull('r.requested_by_user_id');
                    }
                }
            });
        }

        $perPage = (int) ($filters['per_page'] ?? 10);
        $page = $query->orderByDesc('d.id')->paginate(
            $perPage,
            [
                'd.id', 'd.email', 'd.status', 'd.attempts', 'd.error_message', 'd.sent_at', 'd.failed_at', 'd.queued_at',
                'r.report_type', 'r.period_start', 'r.period_end', 'r.parameters', 'r.requested_by_user_id',
            ],
            'page',
            (int) ($filters['page'] ?? 1),
        );

        $rows = collect($page->items())
            ->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'email' => $row->email,
                'frequency' => $row->report_type,
                'test' => $row->requested_by_user_id !== null,
                'period_start' => substr($row->period_start, 0, 10),
                'period_end' => substr($row->period_end, 0, 10),
                'scheduled_time' => json_decode($row->parameters ?? '{}', true)['scheduled_time'] ?? null,
                'status' => $row->status,
                'attempts' => (int) $row->attempts,
                'error_message' => $row->error_message,
                'recorded_at' => CarbonImmutable::parse($row->sent_at ?? $row->failed_at ?? $row->queued_at, 'UTC')->toIso8601String(),
            ])
            ->values()
            ->all();

        return response()->json([
            'data' => ['deliveries' => $rows],
            'meta' => [
                'total' => $page->total(),
                'unfiltered_total' => $unfilteredTotal,
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    /** @return array<string, mixed> */
    private function data(string $frequency, ?object $schedule): array
    {
        $emails = $schedule ? DB::table('report_schedule_recipients as sr')
            ->join('report_recipients as r', 'r.id', '=', 'sr.report_recipient_id')
            ->where('sr.report_schedule_id', $schedule->id)->pluck('r.email')->map(fn (string $email): string => mb_strtolower($email))->sort()->values()->all() : [];
        $data = [
            'frequency' => $frequency,
            'send_time' => substr($schedule->send_time ?? '07:00', 0, 5),
            'day_of_month' => $frequency === 'monthly' ? (int) ($schedule->day_of_month ?? 1) : null,
            'is_enabled' => (bool) ($schedule->is_enabled ?? false),
            'recipients' => $emails,
        ];
        if ($frequency === 'monthly') {
            $data += [
                'period_mode' => isset($schedule->period_start) ? 'custom' : 'previous',
                'period_start' => isset($schedule->period_start) ? substr($schedule->period_start, 0, 10) : null,
                'period_end' => isset($schedule->period_end) ? substr($schedule->period_end, 0, 10) : null,
                'send_on_date' => isset($schedule->send_on_date) ? substr($schedule->send_on_date, 0, 10) : null,
            ];
        }

        return $data + ['revision' => hash_hmac('sha256', json_encode([$schedule->updated_at ?? null, $data], JSON_THROW_ON_ERROR), config('app.key'))];
    }

    /** @param array<string, mixed> $data */
    private function response(array $data): JsonResponse
    {
        return response()->json(['data' => $data])->header('Cache-Control', 'no-store, private');
    }
}
