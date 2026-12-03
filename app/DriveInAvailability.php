<?php

namespace App;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class DriveInAvailability
{
    public function vehicles(): Builder
    {
        return DB::table('work_session_services as held')->join('work_sessions as session', 'session.id', '=', 'held.work_session_id')
            ->where('session.status', 'open')
            ->whereExists(fn (Builder $event): Builder => $event->selectRaw('1')->from('service_events')->whereColumn('work_session_service_id', 'held.id')->where('event_type', 'drive_in'))
            ->whereNotExists(fn (Builder $newer): Builder => $newer->selectRaw('1')->from('work_session_services as newer')->whereColumn('newer.work_session_id', 'held.work_session_id')->whereColumn('newer.id', '>', 'held.id')
                ->whereExists(fn (Builder $event): Builder => $event->selectRaw('1')->from('service_events as newer_event')->whereColumn('newer_event.work_session_service_id', 'newer.id')->where('newer_event.event_type', 'drive_in')));
    }

    public function passengers(string $phase = 'departure'): Builder
    {
        $query = DB::table('work_session_services as held')->join('work_sessions as session', 'session.id', '=', 'held.work_session_id')
            ->where('session.status', 'open')->where('held.phase', $phase)
            ->whereExists(fn (Builder $event): Builder => $event->selectRaw('1')->from('service_events')->whereColumn('work_session_service_id', 'held.id')->where('event_type', 'drive_in'))
            ->whereNotExists(fn (Builder $event): Builder => $event->selectRaw('1')->from('service_events')->whereColumn('work_session_service_id', 'held.id')->where('event_type', $phase === 'return' ? 'user_dropped_off' : 'user_boarded'));

        if ($phase === 'departure') {
            $query->whereNotExists(fn (Builder $approval): Builder => $approval->selectRaw('1')->from('boarding_exceptions')->whereColumn('work_session_service_id', 'held.id'));
        }

        return $query;
    }
}
