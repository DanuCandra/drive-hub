<?php

namespace App;

use Illuminate\Support\Facades\DB;

class AttendanceDetail
{
    public function __construct(private ReturnAttendanceComparison $comparison, private ReturnAttendanceReview $reviews, private EarlyAttendance $early) {}

    /** @return array<string, mixed> */
    public function load(object $session): array
    {
        $attendanceEvents = DB::table('attendance_events as e')->leftJoin('users as a', 'a.id', '=', 'e.recorded_by_user_id')
            ->where('e.work_session_id', $session->id)->select(['e.*', 'a.name as actor_name'])->get();
        $services = DB::table('work_session_services as s')->join('passengers as p', 'p.id', '=', 's.passenger_id')
            ->join('users as u', 'u.id', '=', 'p.user_id')->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('boarding_exceptions as approval', 'approval.work_session_service_id', '=', 's.id')
            ->leftJoin('users as approver', 'approver.id', '=', 'approval.approved_by_user_id')
            ->where('s.work_session_id', $session->id)->orderBy('s.id')
            ->select(['s.*', 'u.name as user_name', 'u.nik as user_nik', 'v.plate_number', 'v.brand', 'v.model',
                'approval.id as boarding_exception_id', 'approval.approved_at', 'approval.reason as approval_reason', 'approver.name as approved_by'])->get();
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
        $clockInLocationId = $attendanceEvents->firstWhere('event_type', 'clock_in')?->location_id;
        $assessment = $this->comparison->evaluate($session, $returnService, $dropoff, $attendanceEvents->firstWhere('event_type', 'clock_out'), $this->comparison->locations(), $clockInLocationId === null ? null : (int) $clockInLocationId);
        $history = $this->reviews->query()->where('r.work_session_id', $session->id)->get();

        $decorated = $this->reviews->decorate($assessment, $history->first());
        $submission = DB::table('early_attendance_requests as e')->leftJoin('users as u', 'u.id', '=', 'e.reviewed_by_user_id')->where('e.work_session_id', $session->id)->select(['e.*', 'u.name as reviewer_name'])->first();

        return [
            'session' => $session, 'attendance_events' => $attendanceEvents, 'services' => $services, 'service_events' => $serviceEvents,
            'notes' => $notes, 'revisions' => $revisions, 'early_submission' => $submission, 'early_request' => $this->early->projection($submission),
            'return_assessment' => $assessment, 'return_comparison' => $decorated, 'reviews' => $history,
        ];
    }
}
