<?php

namespace App\Http\Controllers\Api\V1;

use App\AttendanceReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListAttendanceReportRequest;
use App\Http\Resources\Api\V1\AdminAttendanceReportResource;
use App\Http\Resources\Api\V1\AdminDailyAttendanceReportResource;
use App\Models\AttendanceRevision;
use App\Models\Driver;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminAttendanceReportController extends Controller
{
    public function __construct(private AttendanceReport $report) {}

    public function __invoke(ListAttendanceReportRequest $request, string $period): JsonResponse
    {
        $filters = $request->validated();
        [$from, $to] = $this->report->range($filters);
        $sessions = $this->report->filteredSessions($filters, $from, $to);
        $summary = $this->report->totals($this->report->withTotals(clone $sessions)->first());
        if ($period === 'monthly') {
            $this->report->monthlyRows($sessions, $filters);
        } else {
            $this->report->withRevisionCount($this->report->dailyRows($sessions));
            $this->report->orderDaily($sessions, $filters);
            $summary['work_days'] = $summary['completed_sessions'];
        }

        return $this->listing($request, $sessions, $filters, ['date_from' => $from, 'date_to' => $to] + $summary);
    }

    public function monthlyDriver(ListAttendanceReportRequest $request, string $driver): JsonResponse
    {
        abort_unless(Driver::whereKey($driver)->exists(), 404, 'Driver tidak ditemukan.');
        $filters = $request->validated() + ['driver_id' => $driver];
        [$from, $to] = $this->report->range($filters);
        $sessions = $this->report->filteredSessions($filters, $from, $to);
        $summary = $this->report->totals($this->report->withTotals(clone $sessions)->first());
        $months = $this->report->monthlyBreakdown(clone $sessions);
        $this->report->withRevisionCount($this->report->dailyRows($sessions));
        $this->report->orderDaily($sessions, $filters);

        return $this->listing($request, $sessions, $filters, ['date_from' => $from, 'date_to' => $to, 'months' => $months] + $summary);
    }

    /** @param array<string, mixed> $filters
     * @param  array<string, mixed>  $summary
     */
    private function listing(Request $request, Builder $sessions, array $filters, array $summary): JsonResponse
    {
        $page = $sessions->paginate((int) ($filters['per_page'] ?? 10));

        return response()->json([
            'data' => AdminAttendanceReportResource::collection($page->getCollection())->resolve($request),
            'meta' => [
                ...$summary,
                'total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
            ],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function export(ListAttendanceReportRequest $request, string $period): BinaryFileResponse
    {
        return $this->download($period, $request->validated());
    }

    public function monthlyDriverExport(ListAttendanceReportRequest $request, string $driver): BinaryFileResponse
    {
        abort_unless(Driver::whereKey($driver)->exists(), 404, 'Driver tidak ditemukan.');
        $filters = $request->validated();
        unset($filters['sort'], $filters['direction']);

        return $this->download('monthly', $filters + ['driver_id' => $driver]);
    }

    /** @param array<string, mixed> $filters */
    private function download(string $period, array $filters): BinaryFileResponse
    {
        $file = $this->report->workbook($period, $filters);

        return response()->download($file['path'], $file['filename'], [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, private',
        ])->deleteFileAfterSend();
    }

    public function show(Request $request, string $attendance): JsonResponse
    {
        abort_unless($request->user()->can('reports.view'), 403, 'Akses tidak diizinkan.');

        return $this->session($request, $this->report->sessions()->where('w.id', $attendance));
    }

    public function monthlySession(Request $request, string $driver, string $attendance): JsonResponse
    {
        abort_unless($request->user()->can('reports.monthly.view'), 403, 'Akses tidak diizinkan.');

        return $this->session($request, $this->report->sessions()->where('w.driver_id', $driver)->where('w.id', $attendance));
    }

    private function session(Request $request, Builder $query): JsonResponse
    {
        $session = $this->report->dailyRows($query)->first();
        abort_unless($session, 404, 'Rekap harian tidak ditemukan.');
        $events = DB::table('attendance_events as e')->join('users as actor', 'actor.id', '=', 'e.recorded_by_user_id')
            ->where('e.work_session_id', $session->id)->get(['e.*', 'actor.name as actor_name'])->keyBy('event_type');
        $assignments = DB::table('return_assignments as a')->join('users as actor', 'actor.id', '=', 'a.selected_by_user_id')
            ->where('a.work_session_id', $session->id)->orderBy('a.selected_at')->orderBy('a.id')
            ->get(['a.destination_type', 'a.selection_snapshot', 'a.selected_at', 'a.superseded_at', 'actor.name as actor_name']);
        $revisions = AttendanceRevision::where('work_session_id', $session->id)
            ->with('revisedBy:id,name')->orderByDesc('revision_number')->get();

        return (new AdminDailyAttendanceReportResource(compact('session', 'events', 'assignments', 'revisions')))
            ->response()->header('Cache-Control', 'no-store, private');
    }
}
