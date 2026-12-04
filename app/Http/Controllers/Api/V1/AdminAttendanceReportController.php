<?php

namespace App\Http\Controllers\Api\V1;

use App\AttendanceDetail;
use App\AttendanceReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListAttendanceReportRequest;
use App\Http\Resources\Api\V1\AdminAttendanceDetailResource;
use App\Http\Resources\Api\V1\AdminAttendanceReportResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminAttendanceReportController extends Controller
{
    public function __construct(private AttendanceReport $report) {}

    public function __invoke(ListAttendanceReportRequest $request, string $period): JsonResponse
    {
        $filters = $request->validated();
        $monthly = $period === 'monthly';
        [$from, $to] = $this->report->range($filters);
        $sessions = $this->report->filteredSessions($filters, $from, $to);
        $summary = (clone $sessions)
            ->selectRaw("SUM(CASE WHEN w.status = 'completed' THEN CAST(w.recognized_duration_minutes AS BIGINT) END) AS minutes")
            ->selectRaw("COUNT(CASE WHEN w.status = 'completed' THEN w.recognized_duration_minutes END) AS work_days")
            ->selectRaw("COUNT(CASE WHEN w.status = 'open' THEN 1 END) AS open_days")
            ->first();
        if ($monthly) {
            $this->report->monthlyRows($sessions, $filters);
        } else {
            $this->report->dailyFields($sessions);
            $this->report->orderDaily($sessions, $filters);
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

    public function export(ListAttendanceReportRequest $request, string $period): BinaryFileResponse
    {
        $file = $this->report->workbook($period, $request->validated());

        return response()->download($file['path'], $file['filename'], [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ])->deleteFileAfterSend();
    }

    public function show(Request $request, string $attendance, AttendanceDetail $detail): JsonResponse
    {
        abort_unless($request->user()->can('reports.view'), 403, 'Akses tidak diizinkan.');
        $session = $this->report->sessions()->where('w.id', $attendance)->first(['w.*', 'u.name as driver_name', 'u.nik as driver_nik']);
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
}
