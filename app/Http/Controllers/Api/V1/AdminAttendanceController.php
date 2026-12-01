<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListAdminAttendanceRequest;
use App\Http\Resources\Api\V1\AdminAttendanceResource;
use App\ReturnAttendanceComparison;
use App\ReturnAttendancePolicy;
use App\ReturnAttendanceReview;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminAttendanceController extends Controller
{
    public function index(ListAdminAttendanceRequest $request, ReturnAttendanceComparison $comparison, ReturnAttendancePolicy $policy, ReturnAttendanceReview $reviews): JsonResponse
    {
        $filters = $request->validated();
        $query = DB::table('work_sessions as w')
            ->join('drivers as d', 'd.id', '=', 'w.driver_id')
            ->join('users as u', 'u.id', '=', 'd.user_id');
        $total = (clone $query)->count();
        $query->whereBetween('w.service_date', [$filters['date_from'], $filters['date_to']]);
        if (! empty($filters['driver_id'])) {
            $query->where('w.driver_id', $filters['driver_id']);
        }
        if (! empty($filters['status'])) {
            $query->where('w.status', $filters['status']);
        }
        $this->search($query, $filters['q'] ?? '');
        $sort = [
            'service_date' => 'w.service_date', 'driver' => 'u.name',
            'start_at' => 'w.recognized_start_at', 'end_at' => 'w.recognized_end_at',
            'duration_minutes' => 'w.recognized_duration_minutes', 'w.calculation_snapshot', 'returning.id as return_service_id', 'returning.selection_snapshot as return_selection_snapshot', 'dropped.id as dropoff_event_id', 'dropped.recorded_at as dropoff_at', 'clock_out.id as clock_out_event_id', 'clock_out.location_id as clock_out_location_id', 'status' => 'w.status',
        ][$filters['sort'] ?? 'service_date'];
        $page = $query
            ->leftJoin('attendance_events as clock_in', fn (JoinClause $join): JoinClause => $join->on('clock_in.work_session_id', '=', 'w.id')->where('clock_in.event_type', 'clock_in'))
            ->leftJoin('attendance_events as clock_out', fn (JoinClause $join): JoinClause => $join->on('clock_out.work_session_id', '=', 'w.id')->where('clock_out.event_type', 'clock_out'))
            ->leftJoin('work_session_services as returning', fn (JoinClause $join): JoinClause => $join->on('returning.work_session_id', '=', 'w.id')->where('returning.phase', 'return'))
            ->leftJoin('service_events as dropped', fn (JoinClause $join): JoinClause => $join->on('dropped.work_session_service_id', '=', 'returning.id')->where('dropped.event_type', 'user_dropped_off'))
            ->select(['w.id', 'w.driver_id', 'w.service_date', 'w.status', 'w.recognized_start_at', 'w.recognized_end_at', 'w.recognized_duration_minutes', 'w.calculation_snapshot', 'returning.id as return_service_id', 'returning.selection_snapshot as return_selection_snapshot', 'dropped.id as dropoff_event_id', 'dropped.recorded_at as dropoff_at', 'clock_out.id as clock_out_event_id', 'clock_out.location_id as clock_out_location_id',
                'u.name as driver_name', 'u.nik as driver_nik', 'clock_in.recorded_at as clock_in_at', 'clock_out.recorded_at as clock_out_at',
                'clock_in.location_snapshot as clock_in_snapshot', 'clock_out.location_snapshot as clock_out_snapshot'])
            ->orderBy($sort, $filters['direction'] ?? 'desc')->orderBy('w.id', 'desc')
            ->paginate((int) ($filters['per_page'] ?? 10));

        $limits = $policy->values();
        $latestIds = DB::table('attendance_reviews')->whereIn('work_session_id', $page->getCollection()->pluck('id'))
            ->whereNotNull('comparison_snapshot')->whereIn('action', ['accepted_as_reasonable', 'reopened'])->selectRaw('MAX(id)')->groupBy('work_session_id');
        $latest = $reviews->query()->whereIn('r.id', $latestIds)->get()->keyBy('work_session_id');
        $page->getCollection()->each(function (object $record) use ($comparison, $limits, $reviews, $latest): void {
            $record->return_comparison = $reviews->decorate($comparison->fromRow($record, $limits), $latest->get($record->id));
        });

        return response()->json([
            'data' => AdminAttendanceResource::collection($page->getCollection())->resolve($request),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'unfiltered_total' => $total],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function drivers(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('attendance.view'), 403, 'Akses tidak diizinkan.');
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = DB::table('drivers as d')->join('users as u', 'u.id', '=', 'd.user_id');
        $this->search($query, $filters['q'] ?? '');
        $page = $query->select(['d.id', 'u.name', 'u.nik'])->orderBy('u.name')->orderBy('d.id')->paginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn (object $driver): array => ['id' => (string) $driver->id, 'text' => $driver->name.' · '.$driver->nik])->all(),
            'meta' => ['has_more' => $page->hasMorePages()],
        ])->header('Cache-Control', 'no-store, private');
    }

    private function search(Builder $query, string $value): void
    {
        if ($value === '') {
            return;
        }
        $term = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $value).'%';
        $query->where(fn (Builder $search): Builder => $search->whereRaw("u.name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("u.nik LIKE ? ESCAPE '!'", [$term]));
    }
}
