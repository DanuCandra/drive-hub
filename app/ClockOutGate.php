<?php

namespace App;

use Illuminate\Support\Facades\DB;

class ClockOutGate
{
    public function canClose(object $session): bool
    {
        if ($session->status !== 'open' || $session->recognized_start_at === null || $session->calculated_start_at === null) {
            return false;
        }
        $events = DB::table('attendance_events')->where('work_session_id', $session->id)->pluck('event_type');

        return $events->contains('clock_in') && ! $events->contains('clock_out') && $this->dropoff((int) $session->id) !== null;
    }

    public function dropoff(int $sessionId): ?object
    {
        return DB::table('work_session_services as returning')
            ->join('service_events as drive_in', 'drive_in.work_session_service_id', '=', 'returning.id')
            ->join('service_events as dropped', 'dropped.work_session_service_id', '=', 'returning.id')
            ->where('returning.work_session_id', $sessionId)->where('returning.phase', 'return')
            ->where('drive_in.event_type', 'drive_in')->where('dropped.event_type', 'user_dropped_off')
            ->whereColumn('dropped.recorded_at', '>=', 'drive_in.recorded_at')
            ->where('dropped.recorded_at', '<=', now('UTC')->format('Y-m-d H:i:s.u'))
            ->first(['dropped.id', 'dropped.recorded_at', 'returning.id as return_service_id']);
    }
}
