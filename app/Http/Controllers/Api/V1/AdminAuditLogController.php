<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListAdminAuditEmailRequest;
use App\Http\Requests\Api\V1\ListAdminAuditLogRequest;
use App\Http\Resources\Api\V1\AdminAuditLogResource;
use App\Models\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class AdminAuditLogController extends Controller
{
    public function index(ListAdminAuditLogRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $baseQuery = AuditLog::query();
        if (isset($filters['group'])) {
            $baseQuery->whereIn('action', AuditLog::actionsForGroup($filters['group']));
        }

        $total = (clone $baseQuery)->count();
        $query = $baseQuery
            ->select([
                'id',
                'actor_user_id',
                'actor_role',
                'action',
                'subject_type',
                'subject_id',
                'before_values',
                'after_values',
                'ip_address',
                'user_agent',
                'occurred_at',
            ])
            ->with('actor:id,name,nik');

        if (isset($filters['date_from'])) {
            $query->where('occurred_at', '>=', $this->utcDay($filters['date_from'])->format('Y-m-d H:i:s'));
        }
        if (isset($filters['date_to'])) {
            $query->where('occurred_at', '<', $this->utcDay($filters['date_to'])->addDay()->format('Y-m-d H:i:s'));
        }
        if (isset($filters['category'])) {
            $query->whereIn('action', AuditLog::actionsForCategory($filters['category']));
        }
        if (isset($filters['actor_role'])) {
            if ($filters['actor_role'] === 'system') {
                $query->where(function (Builder $roleScope): void {
                    $roleScope->where('actor_role', 'system')->orWhereNull('actor_role');
                });
            } else {
                $query->where('actor_role', $filters['actor_role']);
            }
        }
        if (isset($filters['action'])) {
            $query->where('action', $filters['action']);
        }

        $keyword = trim($filters['q'] ?? '');
        if ($keyword !== '') {
            $term = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $keyword).'%';
            $actions = array_keys(array_filter(
                AuditLog::ACTIONS,
                static fn (array $action): bool => Str::contains($action[2], $keyword, ignoreCase: true),
            ));
            $query->where(function (Builder $search) use ($term, $actions): void {
                $search->whereHas('actor', function (Builder $actor) use ($term): void {
                    $actor->whereRaw("name LIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("nik LIKE ? ESCAPE '!'", [$term]);
                })->orWhereRaw("ip_address LIKE ? ESCAPE '!'", [$term]);

                if ($actions !== []) {
                    $search->orWhereIn('action', $actions);
                }
            });
        }

        $page = $query->orderByDesc('occurred_at')->orderByDesc('id')->paginate((int) ($filters['per_page'] ?? 10));

        return response()->json([
            'data' => AdminAuditLogResource::collection($page->getCollection())->resolve($request),
            'meta' => ['total' => $page->total(), 'unfiltered_total' => $total],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function emails(ListAdminAuditEmailRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $baseQuery = DB::table('report_deliveries as d')
            ->join('report_runs as r', 'r.id', '=', 'd.report_run_id')
            ->join('report_schedules as s', 's.id', '=', 'r.report_schedule_id')
            ->leftJoin('users as req', 'req.id', '=', 'r.requested_by_user_id')
            ->whereIn('s.code', ['DAILY', 'MONTHLY'])
            ->whereNotNull('r.file_path');

        $unfilteredTotal = (clone $baseQuery)->count();
        $query = clone $baseQuery;

        if (isset($filters['date_from'])) {
            $query->whereRaw(
                'COALESCE(d.sent_at, d.failed_at, d.queued_at, d.created_at) >= ?',
                [$this->utcDay($filters['date_from'])->format('Y-m-d H:i:s')],
            );
        }
        if (isset($filters['date_to'])) {
            $query->whereRaw(
                'COALESCE(d.sent_at, d.failed_at, d.queued_at, d.created_at) < ?',
                [$this->utcDay($filters['date_to'])->addDay()->format('Y-m-d H:i:s')],
            );
        }
        if (isset($filters['frequency'])) {
            $query->where('r.report_type', $filters['frequency']);
        }
        if (isset($filters['status'])) {
            $query->where('d.status', $filters['status']);
        }
        if (isset($filters['source'])) {
            if ($filters['source'] === 'test') {
                $query->whereNotNull('r.requested_by_user_id');
            } else {
                $query->whereNull('r.requested_by_user_id');
            }
        }

        $keyword = trim($filters['q'] ?? '');
        if ($keyword !== '') {
            $term = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $keyword).'%';
            $query->where(function (QueryBuilder $search) use ($term, $keyword): void {
                $search->whereRaw("d.email LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("d.recipient_name LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("d.error_message LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("req.name LIKE ? ESCAPE '!'", [$term])
                    ->orWhereRaw("req.nik LIKE ? ESCAPE '!'", [$term])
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
                    if (Str::startsWith('uji', $lower) || Str::startsWith('tes', $lower)) {
                        $search->orWhereNotNull('r.requested_by_user_id');
                    }
                    if (Str::startsWith('otomatis', $lower) || Str::startsWith('jadwal', $lower)) {
                        $search->orWhereNull('r.requested_by_user_id');
                    }
                }
            });
        }

        $counts = (clone $query)
            ->selectRaw("SUM(CASE WHEN d.status = 'sent' THEN 1 ELSE 0 END) as sent_count")
            ->selectRaw("SUM(CASE WHEN d.status = 'failed' THEN 1 ELSE 0 END) as failed_count")
            ->selectRaw("SUM(CASE WHEN d.status IN ('pending', 'sending') THEN 1 ELSE 0 END) as pending_count")
            ->first();

        $perPage = (int) ($filters['per_page'] ?? 10);
        $page = $query
            ->orderByRaw('COALESCE(d.sent_at, d.failed_at, d.queued_at, d.created_at) DESC')
            ->orderByDesc('d.id')
            ->paginate(
                $perPage,
                [
                    'd.id',
                    'd.email',
                    'd.recipient_name',
                    'd.status',
                    'd.attempts',
                    'd.error_message',
                    'd.queued_at',
                    'd.sent_at',
                    'd.failed_at',
                    'd.created_at',
                    'r.report_type',
                    'r.period_start',
                    'r.period_end',
                    'r.file_path',
                    'r.row_count',
                    'r.parameters',
                    'r.requested_by_user_id',
                    'req.name as requester_name',
                    'req.nik as requester_nik',
                    'req.role as requester_role',
                ],
                'page',
                (int) ($filters['page'] ?? 1),
            );

        $rows = collect($page->items())
            ->map(function (object $row): array {
                $decoded = json_decode((string) ($row->parameters ?? '{}'), true);
                $parameters = is_array($decoded) ? $decoded : [];
                $isTest = $row->requested_by_user_id !== null;
                $recordedTimestamp = $row->sent_at ?? $row->failed_at ?? $row->queued_at ?? $row->created_at;

                return [
                    'id' => (string) $row->id,
                    'recorded_at' => CarbonImmutable::parse((string) $recordedTimestamp, 'UTC')->toISOString(),
                    'queued_at' => $row->queued_at !== null ? CarbonImmutable::parse((string) $row->queued_at, 'UTC')->toISOString() : null,
                    'sent_at' => $row->sent_at !== null ? CarbonImmutable::parse((string) $row->sent_at, 'UTC')->toISOString() : null,
                    'failed_at' => $row->failed_at !== null ? CarbonImmutable::parse((string) $row->failed_at, 'UTC')->toISOString() : null,
                    'frequency' => $row->report_type,
                    'frequency_label' => $row->report_type === 'monthly' ? 'Bulanan' : 'Harian',
                    'source' => $isTest ? 'test' : 'scheduled',
                    'source_label' => $isTest ? 'Tes manual' : 'Otomatis terjadwal',
                    'triggered_by_name' => $isTest ? ($row->requester_name ?? 'Admin') : 'Sistem',
                    'triggered_by_nik' => $isTest ? $row->requester_nik : null,
                    'triggered_by_role' => $isTest ? $row->requester_role : 'system',
                    'email' => $row->email,
                    'recipient_name' => $row->recipient_name,
                    'period_start' => substr((string) $row->period_start, 0, 10),
                    'period_end' => substr((string) $row->period_end, 0, 10),
                    'scheduled_time' => $parameters['scheduled_time'] ?? null,
                    'filename' => basename((string) $row->file_path),
                    'row_count' => (int) $row->row_count,
                    'status' => $row->status,
                    'status_label' => match ($row->status) {
                        'sent' => 'Terkirim',
                        'failed' => 'Gagal',
                        'sending' => 'Mengirim',
                        default => 'Menunggu',
                    },
                    'attempts' => (int) $row->attempts,
                    'error_message' => $row->error_message,
                ];
            })
            ->values()
            ->all();

        return response()->json([
            'data' => $rows,
            'meta' => [
                'total' => $page->total(),
                'unfiltered_total' => $unfilteredTotal,
                'current_page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(),
                'sent_count' => (int) ($counts->sent_count ?? 0),
                'failed_count' => (int) ($counts->failed_count ?? 0),
                'pending_count' => (int) ($counts->pending_count ?? 0),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, string $audit): JsonResponse
    {
        Gate::authorize('audit.view');
        $log = AuditLog::query()->with('actor:id,name,nik')->findOrFail($audit);

        return (new AdminAuditLogResource($log))->withChanges()->response()->header('Cache-Control', 'no-store, private');
    }

    private function utcDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, 'Asia/Jakarta')->startOfDay()->utc();
    }
}
