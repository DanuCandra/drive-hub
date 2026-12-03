<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListAdminAttendanceRequest;
use App\Http\Resources\Api\V1\AdminAttendanceResource;
use App\ReturnAttendanceComparison;
use App\ReturnAttendanceReview;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminAttendanceController extends Controller
{
    public function index(ListAdminAttendanceRequest $request, ReturnAttendanceComparison $comparison, ReturnAttendanceReview $reviews): JsonResponse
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
        if (! empty($filters['early_status'])) {
            $query->whereExists(fn (Builder $early): Builder => $early->selectRaw('1')->from('early_attendance_requests as early_filter')->whereColumn('early_filter.work_session_id', 'w.id')->where('early_filter.status', $filters['early_status']));
        }
        $sort = [
            'service_date' => 'w.service_date', 'driver' => 'u.name',
            'start_at' => 'w.recognized_start_at', 'end_at' => 'w.recognized_end_at',
            'duration_minutes' => 'w.recognized_duration_minutes', 'status' => 'w.status',
        ][$filters['sort'] ?? 'service_date'];
        $page = $comparison->withEvidence($query
            ->leftJoin('early_attendance_requests as early', 'early.work_session_id', '=', 'w.id')
            ->select(['w.id', 'w.driver_id', 'w.service_date', 'w.status', 'w.recognized_start_at', 'w.recognized_end_at', 'w.recognized_duration_minutes', 'w.calculation_snapshot', 'u.name as driver_name', 'u.nik as driver_nik', 'early.status as early_status']))
            ->orderBy($sort, $filters['direction'] ?? 'desc')->orderBy('w.id', 'desc')
            ->paginate((int) ($filters['per_page'] ?? 10));

        $reviews->decorateRows($page->getCollection(), $comparison);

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
