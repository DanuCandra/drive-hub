<?php

namespace App;

use Illuminate\Support\Facades\DB;

class ReturnServiceGate
{
    public function boarding(int $sessionId): ?object
    {
        return DB::table('work_session_services as departure')
            ->join('service_events as drive_in', 'drive_in.work_session_service_id', '=', 'departure.id')
            ->join('service_events as boarded', 'boarded.work_session_service_id', '=', 'departure.id')
            ->where('departure.work_session_id', $sessionId)->where('departure.phase', 'departure')
            ->where('drive_in.event_type', 'drive_in')->where('boarded.event_type', 'user_boarded')
            ->whereColumn('boarded.recorded_at', '>=', 'drive_in.recorded_at')
            ->where('boarded.recorded_at', '<=', now('UTC')->format('Y-m-d H:i:s.u'))
            ->first(['boarded.id', 'boarded.recorded_at', 'departure.id as departure_service_id']);
    }

    public function canStart(object $session): bool
    {
        if ($session->status !== 'open') {
            return false;
        }
        $events = DB::table('attendance_events')->where('work_session_id', $session->id)->pluck('event_type');

        return $events->contains('clock_in') && ! $events->contains('clock_out') && $this->boarding((int) $session->id) !== null
            && ! DB::table('work_session_services')->where('work_session_id', $session->id)->where('phase', 'return')->exists();
    }
}
