<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AdminOverviewResource;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminOverviewController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('dashboard.view'), 403, 'Akses tidak diizinkan.');

        return (new AdminOverviewResource([
            'drivers' => Driver::query()->count(),
            'active_drivers' => Driver::whereHas('user', fn (Builder $query): Builder => $query->where('role', 'driver')->where('is_active', true))->count(),
            'users' => Passenger::query()->count(),
            'vehicles' => Vehicle::query()->count(),
            'locations' => Location::query()->count(),
            'updated_at' => now('UTC')->toIso8601String(),
            'operations' => $request->user()->can('attendance.view')
                ? $this->operations(CarbonImmutable::today('Asia/Jakarta'))
                : null,
        ]))->response()->header('Cache-Control', 'no-store, private');
    }

    /** @return array<string, mixed> */
    private function operations(CarbonImmutable $today): array
    {
        $start = $today->subDays(6);
        $daily = DB::table('work_sessions')
            ->whereBetween('service_date', [$start->toDateString(), $today->toDateString()])
            ->select('service_date')
            ->selectRaw('COUNT(*) AS started, COUNT(recognized_end_at) AS completed')
            ->selectRaw('SUM(CASE WHEN recognized_end_at IS NOT NULL THEN CAST(recognized_duration_minutes AS BIGINT) END) AS minutes')
            ->groupBy('service_date')
            ->get()->keyBy(fn (object $day): string => substr($day->service_date, 0, 10));

        $days = [];
        for ($date = $start; $date <= $today; $date = $date->addDay()) {
            $label = $date->toDateString();
            $day = $daily->get($label);
            $days[] = [
                'date' => $label,
                'started' => (int) ($day->started ?? 0),
                'completed' => (int) ($day->completed ?? 0),
                'minutes' => isset($day->minutes) ? (int) $day->minutes : null,
            ];
        }

        $open = DB::table('work_sessions as w')
            ->leftJoin('return_assignments as a', fn (JoinClause $join): JoinClause => $join
                ->on('a.work_session_id', '=', 'w.id')->whereNull('a.superseded_at'))
            ->whereNull('w.recognized_end_at')
            ->selectRaw('COUNT(*) AS total, COUNT(CASE WHEN a.id IS NULL THEN 1 END) AS working')
            ->selectRaw('COUNT(CASE WHEN a.destination_type = ? THEN 1 END) AS waiting_user', ['MESS'])
            ->selectRaw('COUNT(CASE WHEN a.destination_type = ? THEN 1 END) AS waiting_security', ['AST'])
            ->selectRaw('COUNT(CASE WHEN w.service_date < ? THEN 1 END) AS previous_days', [$today->toDateString()])
            ->first();

        return [
            'open_sessions' => [
                'total' => (int) $open->total,
                'working' => (int) $open->working,
                'waiting_user' => (int) $open->waiting_user,
                'waiting_security' => (int) $open->waiting_security,
                'previous_days' => (int) $open->previous_days,
            ],
            'completed_today' => (int) ($daily->get($today->toDateString())->completed ?? 0),
            'work_minutes' => array_sum(array_column($days, 'minutes')),
            'days' => $days,
        ];
    }
}
