<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListAttendanceHistoryRequest;
use App\Http\Resources\Api\V1\AttendanceHistoryResource;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AttendanceHistoryController extends Controller
{
    public function index(ListAttendanceHistoryRequest $request): JsonResponse
    {
        $actor = $request->user();
        $filters = $request->validated();
        $query = DB::table('work_sessions as s')
            ->leftJoin('return_assignments as a', function (JoinClause $join): void {
                $join->on('a.work_session_id', '=', 's.id')->whereNull('a.superseded_at');
            })
            ->leftJoin('attendance_events as clock_out', function (JoinClause $join) use ($actor): void {
                $join->on('clock_out.work_session_id', '=', 's.id')->where('clock_out.event_type', 'clock_out');
                if ($actor->role !== 'driver') {
                    $join->on('clock_out.return_assignment_id', '=', 'a.id');
                }
            })
            ->whereBetween('s.service_date', [$filters['start'], $filters['end']])
            ->select([
                's.id', 's.service_date', 's.recognized_end_at',
                'a.destination_type', 'a.selection_snapshot', 'a.selected_at',
                'clock_out.recorded_at as actual_end_at', 'clock_out.location_name as clock_out_location',
            ]);

        if ($actor->role === 'driver') {
            $query->where('s.driver_id', $actor->driver?->id)
                ->whereNotNull('s.driver_id')
                ->leftJoin('attendance_events as clock_in', function (JoinClause $join): void {
                    $join->on('clock_in.work_session_id', '=', 's.id')->where('clock_in.event_type', 'clock_in');
                })
                ->addSelect(['s.recognized_start_at', 's.recognized_duration_minutes', 'clock_in.location_name as clock_in_location'])
                ->addSelect(['has_correction' => DB::table('attendance_revisions as r')->selectRaw('1')->whereColumn('r.work_session_id', 's.id')->limit(1)]);
        } elseif ($actor->role === 'user') {
            $query->join('passengers as p', 'p.id', '=', 'a.passenger_id')
                ->where('p.user_id', $actor->id)->where('a.destination_type', 'MESS');
        } else {
            abort_unless($actor->role === 'security', 403);
            $query->join('drivers as d', 'd.id', '=', 's.driver_id')->join('users as driver', 'driver.id', '=', 'd.user_id')
                ->where('a.destination_type', 'AST')->where('clock_out.actor_role', 'security')
                ->where('clock_out.recorded_by_user_id', $actor->id)
                ->addSelect(['driver.name as driver_name', 'driver.nik as driver_nik']);
        }

        $meta = [];
        if ($actor->role === 'security') {
            $meta['unfiltered_total'] = (clone $query)->count();
            $keyword = trim($filters['q'] ?? '');
            if ($keyword !== '') {
                $term = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $keyword).'%';
                $query->where(function (Builder $search) use ($term): void {
                    $search->whereRaw("driver.name LIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("driver.nik LIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("clock_out.location_name LIKE ? ESCAPE '!'", [$term]);
                });
            }
        }

        $timeColumn = match ($actor->role) {
            'driver' => 's.recognized_start_at',
            'user' => 'a.selected_at',
            'security' => 'clock_out.recorded_at',
        };
        $page = $query->orderByDesc('s.service_date')->orderByDesc($timeColumn)->orderByDesc('s.id')
            ->paginate($filters['per_page'] ?? ($actor->role === 'security' ? 10 : 7), ['*'], 'page', $filters['page'] ?? 1);

        return AttendanceHistoryResource::collection($page)->additional(['meta' => $meta])
            ->response()->header('Cache-Control', 'no-store, private');
    }
}
