<?php

namespace App\Http\Controllers\Api\V1;

use App\AttendanceCorrection;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AdminAttendanceDetailResource;
use App\ReturnAttendanceComparison;
use App\ReturnAttendancePolicy;
use App\ReturnAttendanceReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminAttendanceDetailController extends Controller
{
    public function __invoke(Request $request, string $attendance, ReturnAttendanceComparison $comparison, ReturnAttendancePolicy $policy, ReturnAttendanceReview $reviews, AttendanceCorrection $correction): JsonResponse
    {
        abort_unless($request->user()->can('attendance.view'), 403, 'Akses tidak diizinkan.');
        $session = DB::table('work_sessions as w')->join('drivers as d', 'd.id', '=', 'w.driver_id')
            ->join('users as u', 'u.id', '=', 'd.user_id')->where('w.id', $attendance)
            ->select(['w.*', 'u.name as driver_name', 'u.nik as driver_nik'])->first();
        abort_unless($session, 404, 'Absensi tidak ditemukan.');
        $attendanceEvents = DB::table('attendance_events as e')->leftJoin('users as a', 'a.id', '=', 'e.recorded_by_user_id')
            ->where('e.work_session_id', $session->id)->select(['e.*', 'a.name as actor_name'])->get();
        $services = DB::table('work_session_services as s')->join('passengers as p', 'p.id', '=', 's.passenger_id')
            ->join('users as u', 'u.id', '=', 'p.user_id')->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->where('s.work_session_id', $session->id)->orderBy('s.id')
            ->select(['s.*', 'u.name as user_name', 'u.nik as user_nik', 'v.plate_number', 'v.brand', 'v.model'])->get();
        $serviceEvents = DB::table('service_events as e')->leftJoin('users as a', 'a.id', '=', 'e.recorded_by_user_id')
            ->whereIn('e.work_session_service_id', $services->pluck('id'))->select(['e.*', 'a.name as actor_name'])->get();
        $notes = DB::table('attendance_notes as n')->leftJoin('users as u', 'u.id', '=', 'n.author_user_id')
            ->where('n.work_session_id', $session->id)->orderBy('n.created_at')->orderBy('n.id')
            ->select(['n.*', 'u.name as author_name'])->get();
        $revisions = DB::table('attendance_revisions as r')->leftJoin('users as u', 'u.id', '=', 'r.revised_by_user_id')
            ->where('r.work_session_id', $session->id)->orderBy('r.revision_number', 'desc')
            ->select(['r.*', 'u.name as author_name'])->get();

        $returnService = $services->firstWhere('phase', 'return');
        $dropoff = $returnService ? $serviceEvents->first(fn (object $event): bool => (int) $event->work_session_service_id === (int) $returnService->id && $event->event_type === 'user_dropped_off') : null;
        $assessment = $comparison->evaluate($session, $returnService, $dropoff, $attendanceEvents->firstWhere('event_type', 'clock_out'), $policy->values());
        $history = $reviews->query()->where('r.work_session_id', $session->id)->get();
        $latest = $history->first();
        $decorated = $reviews->decorate($assessment, $latest);
        $canReview = $request->user()->can('attendance.review') && $session->status === 'completed';

        return (new AdminAttendanceDetailResource([
            'return_comparison' => $decorated, 'reviews' => $history,
            'correction_actions' => ['can_edit' => $request->user()->can('attendance.edit') && $session->status === 'completed', 'revision' => $correction->revision($session, (int) ($revisions->first()?->revision_number ?? 0))],
            'review_actions' => ['revision' => $reviews->revision($session, $assessment, $latest), 'can_accept' => $canReview && $decorated['needs_attention'], 'can_reopen' => $canReview && $decorated['reviewed']],
            'session' => $session, 'attendance_events' => $attendanceEvents,
            'services' => $services, 'service_events' => $serviceEvents, 'notes' => $notes, 'revisions' => $revisions,
        ]))->response()->header('Cache-Control', 'no-store, private');
    }
}
