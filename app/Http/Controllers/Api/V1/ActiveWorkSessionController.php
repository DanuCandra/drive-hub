<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ActiveWorkSessionResource;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ActiveWorkSessionController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('services.view'), 403, 'Akses tidak diizinkan.');

        $sessions = DB::table('work_sessions as w')
            ->join('drivers as d', 'd.id', '=', 'w.driver_id')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->leftJoin('attendance_events as cin', fn (JoinClause $join): JoinClause => $join
                ->on('cin.work_session_id', '=', 'w.id')->where('cin.event_type', 'clock_in'))
            ->leftJoin('return_assignments as a', fn (JoinClause $join): JoinClause => $join
                ->on('a.work_session_id', '=', 'w.id')->whereNull('a.superseded_at'))
            ->whereNull('w.recognized_end_at')
            ->select([
                'w.id', 'w.service_date', 'u.name as driver_name', 'u.nik as driver_nik',
                'cin.recorded_at as clock_in_at', 'cin.location_name as clock_in_location',
                'a.destination_type', 'a.selection_snapshot',
            ])
            ->selectRaw('CASE WHEN w.service_date < ? THEN 1 ELSE 0 END AS needs_review', [now('Asia/Jakarta')->toDateString()])
            ->orderBy('w.service_date')->orderBy('w.recognized_start_at')->orderBy('w.id')
            ->get();

        return response()->json([
            'data' => ActiveWorkSessionResource::collection($sessions)->resolve($request),
        ])->header('Cache-Control', 'no-store, private');
    }
}
