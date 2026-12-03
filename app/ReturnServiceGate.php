<?php

namespace App;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class ReturnServiceGate
{
    private function departed(int $sessionId): Builder
    {
        return DB::table('work_session_services as departure')
            ->join('service_events as drive_in', 'drive_in.work_session_service_id', '=', 'departure.id')
            ->where('departure.work_session_id', $sessionId)->where('departure.phase', 'departure')
            ->where('drive_in.event_type', 'drive_in')->where('drive_in.recorded_at', '<=', now('UTC')->format('Y-m-d H:i:s.u'));
    }

    /** @return array<string, int>|null */
    public function completion(int $sessionId): ?array
    {
        $now = now('UTC')->format('Y-m-d H:i:s.u');
        $departure = $this->departed($sessionId)
            ->leftJoin('service_events as boarded', fn (JoinClause $join): JoinClause => $join->on('boarded.work_session_service_id', '=', 'departure.id')
                ->where('boarded.event_type', 'user_boarded')->whereColumn('boarded.recorded_at', '>=', 'drive_in.recorded_at')->where('boarded.recorded_at', '<=', $now))
            ->leftJoin('boarding_exceptions as approval', fn (JoinClause $join): JoinClause => $join->on('approval.work_session_service_id', '=', 'departure.id')
                ->whereColumn('approval.approved_at', '>=', 'drive_in.recorded_at')->where('approval.approved_at', '<=', $now))
            ->where(fn (Builder $query): Builder => $query->whereNotNull('boarded.id')->orWhereNotNull('approval.id'))
            ->first(['departure.id', 'boarded.id as boarding_event_id', 'approval.id as boarding_exception_id']);

        if (! $departure) {
            return null;
        }

        return ['departure_service_id' => (int) $departure->id] + ($departure->boarding_event_id !== null
            ? ['boarding_event_id' => (int) $departure->boarding_event_id]
            : ['boarding_exception_id' => (int) $departure->boarding_exception_id]);
    }

    public function departureAwaitingBoarding(object $session): ?object
    {
        if (! $this->returnIsPending($session)) {
            return null;
        }

        return $this->departed((int) $session->id)
            ->whereNotExists(fn (Builder $query): Builder => $query->selectRaw('1')->from('service_events')->whereColumn('work_session_service_id', 'departure.id')->where('event_type', 'user_boarded'))
            ->whereNotExists(fn (Builder $query): Builder => $query->selectRaw('1')->from('boarding_exceptions')->whereColumn('work_session_service_id', 'departure.id'))
            ->first(['departure.id']);
    }

    public function exceptionRevision(object $session, object $departure): string
    {
        return hash_hmac('sha256', implode(':', [$session->id, $session->lock_version, $departure->id]), config('app.key'));
    }

    public function canStart(object $session): bool
    {
        return $this->returnIsPending($session) && $this->completion((int) $session->id) !== null;
    }

    private function returnIsPending(object $session): bool
    {
        if ($session->status !== 'open') {
            return false;
        }
        $events = DB::table('attendance_events')->where('work_session_id', $session->id)->pluck('event_type');

        return $events->contains('clock_in') && ! $events->contains('clock_out')
            && ! DB::table('work_session_services')->where('work_session_id', $session->id)->where('phase', 'return')->exists();
    }
}
