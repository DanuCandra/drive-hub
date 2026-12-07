<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListAdminAttendanceRequest;
use App\Http\Resources\Api\V1\AdminAttendanceResource;
use App\Models\Vehicle;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminAttendanceController extends Controller
{
    public function index(ListAdminAttendanceRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $query = DB::table('work_sessions as w')
            ->join('drivers as d', 'd.id', '=', 'w.driver_id')
            ->join('users as u', 'u.id', '=', 'd.user_id');
        $total = (clone $query)->count();
        $query
            ->leftJoin('attendance_events as cin', fn (JoinClause $join): JoinClause => $join->on('cin.work_session_id', '=', 'w.id')->where('cin.event_type', 'clock_in'))
            ->leftJoin('attendance_events as cout', fn (JoinClause $join): JoinClause => $join->on('cout.work_session_id', '=', 'w.id')->where('cout.event_type', 'clock_out'))
            ->leftJoin('return_assignments as a', fn (JoinClause $join): JoinClause => $join->on('a.work_session_id', '=', 'w.id')->whereNull('a.superseded_at'))
            ->whereBetween('w.service_date', [$filters['date_from'], $filters['date_to']]);
        if (isset($filters['driver_id'])) {
            $query->where('w.driver_id', $filters['driver_id']);
        }
        if (isset($filters['vehicle_id'])) {
            $query->where('a.vehicle_id', $filters['vehicle_id']);
        }
        if (isset($filters['destination'])) {
            $query->where('a.destination_type', $filters['destination']);
        }
        if (isset($filters['location_id'])) {
            $query->where(fn (Builder $evidence): Builder => $evidence
                ->where('cin.location_id', $filters['location_id'])
                ->orWhere('cout.location_id', $filters['location_id']));
        }
        if (($filters['status'] ?? null) === 'open') {
            $query->whereNull('w.recognized_end_at');
        } elseif (($filters['status'] ?? null) === 'completed') {
            $query->whereNotNull('w.recognized_end_at');
        }
        $this->search($query, $filters['q'] ?? '', [
            'u.name', 'u.nik', 'cin.location_name', 'cout.location_name',
            'a.selection_snapshot->plate_number', 'a.selection_snapshot->model', 'a.selection_snapshot->brand',
        ]);
        $sort = [
            'service_date' => 'w.service_date', 'driver' => 'u.name',
            'start_at' => 'w.recognized_start_at', 'end_at' => 'w.recognized_end_at',
            'duration_minutes' => 'w.recognized_duration_minutes', 'status' => 'w.recognized_end_at',
        ][$filters['sort'] ?? 'service_date'];
        $page = $query
            ->select(['w.id', 'w.driver_id', 'w.service_date', 'w.recognized_start_at', 'w.recognized_end_at', 'w.recognized_duration_minutes',
                'u.name as driver_name', 'u.nik as driver_nik', 'cin.recorded_at as clock_in_at', 'cin.location_name as clock_in_location',
                'cout.recorded_at as clock_out_at', 'cout.location_name as clock_out_location',
                'a.destination_type', 'a.vehicle_id', 'a.selection_snapshot'])
            ->orderBy($sort, $filters['direction'] ?? 'desc')->orderBy('w.id', 'desc')
            ->paginate((int) ($filters['per_page'] ?? 10));

        return response()->json([
            'data' => AdminAttendanceResource::collection($page->getCollection())->resolve($request),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'unfiltered_total' => $total],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function options(Request $request, string $type = 'drivers'): JsonResponse
    {
        abort_unless($request->user()->can('attendance.view'), 403, 'Akses tidak diizinkan.');
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1', 'max:21474836']]);
        $keyword = $filters['q'] ?? '';

        if ($type === 'vehicles') {
            $vehicles = Vehicle::query();
            if ($keyword !== '') {
                $vehicles->matchingSearch($keyword);
            }
            $query = $vehicles->toBase()->select(['id as option_id', 'model as label', 'plate_number as code']);
        } elseif ($type === 'locations') {
            $query = DB::table('locations')->select(['id as option_id', 'name as label', 'code']);
            $this->search($query, $keyword, ['name', 'code']);
        } else {
            $query = DB::table('drivers as d')->join('users as u', 'u.id', '=', 'd.user_id')
                ->select(['d.id as option_id', 'u.name as label', 'u.nik as code']);
            $this->search($query, $keyword, ['u.name', 'u.nik']);
        }
        $page = $query->orderBy('label')->orderBy('option_id')->simplePaginate(20);

        return response()->json([
            'data' => $page->getCollection()->map(fn (object $option): array => [
                'id' => (string) $option->option_id, 'text' => $option->label.' · '.$option->code,
            ])->all(),
            'meta' => ['has_more' => $page->hasMorePages()],
        ])->header('Cache-Control', 'no-store, private');
    }

    /** @param list<string> $columns */
    private function search(Builder $query, string $value, array $columns): void
    {
        if ($value === '') {
            return;
        }
        $term = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $value).'%';
        $query->where(function (Builder $search) use ($columns, $term): void {
            foreach ($columns as $column) {
                $field = $search->getGrammar()->wrap($column);
                $search->orWhereRaw("$field LIKE ? ESCAPE '!'", [$term]);
            }
        });
    }
}
