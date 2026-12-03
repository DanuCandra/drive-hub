<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AdminOverviewResource;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\Vehicle;
use App\ReturnAttendanceComparison;
use App\ReturnAttendanceReview;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AdminOverviewController extends Controller
{
    public function __invoke(Request $request, ReturnAttendanceComparison $comparison, ReturnAttendanceReview $reviews): JsonResponse
    {
        abort_unless($request->user()->can('dashboard.view'), 403, 'Akses tidak diizinkan.');

        return (new AdminOverviewResource([
            'drivers' => Driver::query()->count(),
            'users' => Passenger::query()->count(),
            'vehicles' => Vehicle::query()->count(),
            'locations' => Location::query()->count(),
            'updated_at' => now('UTC')->toIso8601String(),
            'operations' => $request->user()->can('attendance.view') ? $this->operations($comparison, $reviews) : null,
        ]))->response()->header('Cache-Control', 'no-store, private');
    }

    /** @return array<string, mixed> */
    private function operations(ReturnAttendanceComparison $comparison, ReturnAttendanceReview $reviews): array
    {
        $today = CarbonImmutable::today('Asia/Jakarta');
        $start = $today->subDays(6);
        $recent = DB::table('work_sessions as w')->where('w.service_date', '>=', $start->toDateString())
            ->where('w.service_date', '<', $today->addDay()->toDateString());
        $completed = (clone $recent)->where('w.status', 'completed');
        $workByDate = (clone $completed)->whereNotNull('w.recognized_duration_minutes')
            ->select('w.service_date')->selectRaw('SUM(CAST(w.recognized_duration_minutes AS BIGINT)) as minutes')
            ->groupBy('w.service_date')->get()->groupBy(fn (object $day): string => substr($day->service_date, 0, 10));
        $days = [];
        for ($date = $start; $date <= $today; $date = $date->addDay()) {
            $day = $date->toDateString();
            $days[] = ['date' => $day, 'minutes' => $workByDate->get($day)?->sum('minutes')];
        }

        $earlyCount = 0;
        $returnCount = 0;
        $attentionCount = 0;
        $items = [];
        $candidates = $comparison->withEvidence($recent
            ->join('drivers as d', 'd.id', '=', 'w.driver_id')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->leftJoin('early_attendance_requests as early', 'early.work_session_id', '=', 'w.id')
            ->select(['w.id', 'w.service_date', 'w.status', 'w.calculation_snapshot', 'u.name as driver_name', 'early.status as early_status']))
            ->whereIn('w.status', ['open', 'completed'])
            ->where(fn (Builder $query): Builder => $query->where('early.status', 'pending')->orWhereNotNull('dropped.id'))
            ->orderByDesc('w.service_date')->orderByDesc('w.id');
        $candidates->chunk(250, function (Collection $rows) use ($comparison, $reviews, &$earlyCount, &$returnCount, &$attentionCount, &$items): void {
            $reviews->decorateRows($rows, $comparison);
            foreach ($rows as $row) {
                $early = $row->early_status === 'pending';
                $return = $row->return_comparison['needs_attention'];
                if (! $early && ! $return) {
                    continue;
                }
                $earlyCount += (int) $early;
                $returnCount += (int) $return;
                $attentionCount++;
                if (count($items) < 20) {
                    $items[] = [
                        'id' => (string) $row->id,
                        'date' => substr($row->service_date, 0, 10),
                        'driver' => $row->driver_name,
                        'early_pending' => $early,
                        'return_comparison' => $return ? array_intersect_key($row->return_comparison, array_flip([
                            'status', 'basis', 'return_service_id', 'clock_out_at', 'dropoff_at', 'actual_minutes',
                            'deviation_minutes', 'overdue_minutes', 'reason', 'needs_attention',
                        ])) : null,
                    ];
                }
            }
        });

        return [
            'working' => DB::table('work_sessions as w')->where('w.status', 'open')
                ->whereExists(fn (Builder $query): Builder => $query->selectRaw('1')->from('attendance_events as e')
                    ->whereColumn('e.work_session_id', 'w.id')->where('e.event_type', 'clock_in'))->distinct()->count('w.driver_id'),
            'completed_today' => $completed->where('w.service_date', '>=', $today->toDateString())->count(),
            'early_pending' => $earlyCount,
            'return_attention' => $returnCount,
            'days' => $days,
            'attention_total' => $attentionCount,
            'attention_items' => $items,
        ];
    }
}
