<?php

namespace App\Http\Controllers\Api\V1;

use App\AttendanceDetail;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListAttendanceReportRequest;
use App\Http\Resources\Api\V1\AdminAttendanceDetailResource;
use App\Http\Resources\Api\V1\AdminAttendanceReportResource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminAttendanceReportController extends Controller
{
    public function __invoke(ListAttendanceReportRequest $request, string $period): JsonResponse
    {
        $filters = $request->validated();
        $monthly = $period === 'monthly';
        if (isset($filters['month'])) {
            $month = CarbonImmutable::parse($filters['month'].'-01', 'Asia/Jakarta');
            $from = $month->toDateString();
            $to = $month->endOfMonth()->toDateString();
        } else {
            $from = $filters['date_from'];
            $to = $filters['date_to'];
        }
        $sessions = $this->sessions()->where('w.service_date', '>=', $from);
        if ($to !== '9999-12-31') {
            $sessions->where('w.service_date', '<', CarbonImmutable::parse($to, 'Asia/Jakarta')->addDay()->toDateString());
        }
        if (isset($filters['driver_id'])) {
            $sessions->where('w.driver_id', $filters['driver_id']);
        }
        if (($filters['q'] ?? '') !== '') {
            $term = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $filters['q']).'%';
            $sessions->where(fn (Builder $query): Builder => $query
                ->whereRaw("u.name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("u.nik LIKE ? ESCAPE '!'", [$term]));
        }
        $summary = (clone $sessions)
            ->selectRaw("SUM(CASE WHEN w.status = 'completed' THEN CAST(w.recognized_duration_minutes AS BIGINT) END) AS minutes")
            ->selectRaw("COUNT(CASE WHEN w.status = 'completed' THEN w.recognized_duration_minutes END) AS work_days")
            ->selectRaw("COUNT(CASE WHEN w.status = 'open' THEN 1 END) AS open_days")
            ->first();
        $sessions->select(['w.driver_id', 'u.name as driver_name', 'u.nik as driver_nik']);
        if ($monthly) {
            $sessions->groupBy(['w.driver_id', 'u.name', 'u.nik'])
                ->selectRaw("COUNT(CASE WHEN w.status = 'completed' THEN w.recognized_duration_minutes END) AS work_days")
                ->selectRaw("SUM(CASE WHEN w.status = 'completed' THEN CAST(w.recognized_duration_minutes AS BIGINT) END) AS duration_minutes");
            $sort = ['driver' => 'u.name', 'work_days' => 'work_days', 'duration_minutes' => 'duration_minutes'][$filters['sort'] ?? 'driver'];
            $sessions->orderBy($sort, $filters['direction'] ?? 'asc')->orderBy('w.driver_id');
        } else {
            $this->dailyFields($sessions);
            $sort = ['service_date' => 'w.service_date', 'driver' => 'u.name', 'start_at' => 'w.recognized_start_at', 'end_at' => 'w.recognized_end_at', 'duration_minutes' => 'duration_minutes', 'status' => 'w.status'][$filters['sort'] ?? 'service_date'];
            $sessions->orderBy($sort, $filters['direction'] ?? 'desc')->orderByDesc('w.id');
        }
        $page = $sessions->paginate((int) ($filters['per_page'] ?? 10));

        return response()->json([
            'data' => AdminAttendanceReportResource::collection($page->getCollection())->resolve($request),
            'meta' => [
                'date_from' => $from, 'date_to' => $to,
                'total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'duration_minutes' => $summary->minutes === null ? null : (int) $summary->minutes,
                'work_days' => (int) $summary->work_days, 'open_days' => (int) $summary->open_days,
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, string $attendance, AttendanceDetail $detail): JsonResponse
    {
        abort_unless($request->user()->can('reports.view'), 403, 'Akses tidak diizinkan.');
        $session = $this->sessions()->where('w.id', $attendance)->first(['w.*', 'u.name as driver_name', 'u.nik as driver_nik']);
        abort_unless($session, 404, 'Rekap harian tidak ditemukan.');
        $report = (new AdminAttendanceDetailResource($detail->load($session) + [
            'include_gps' => $request->user()->can('attendance.view'),
        ]))->resolve($request);
        $recognized = $report['times']['recognized'];
        if ($session->status !== 'completed') {
            $recognized['duration_minutes'] = null;
            $report['times']['recognized'] = $recognized;
        }

        return response()->json(['data' => $report + $recognized + [
            'recorded' => $report['times']['actual'],
        ]])->header('Cache-Control', 'no-store, private');
    }

    private function sessions(): Builder
    {
        return DB::table('work_sessions as w')
            ->join('drivers as d', 'd.id', '=', 'w.driver_id')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->whereIn('w.status', ['open', 'completed']);
    }

    private function dailyFields(Builder $sessions): Builder
    {
        return $sessions
            ->select(['w.id', 'w.driver_id', 'u.name as driver_name', 'u.nik as driver_nik', 'w.service_date', 'w.status', 'w.recognized_start_at', 'w.recognized_end_at'])
            ->selectRaw("CASE WHEN w.status = 'completed' THEN w.recognized_duration_minutes END AS duration_minutes");
    }
}
