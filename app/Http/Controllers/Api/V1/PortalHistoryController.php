<?php

namespace App\Http\Controllers\Api\V1;

use App\AttendanceCorrection;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PortalHistoryController extends Controller
{
    public function __invoke(Request $request, AttendanceCorrection $correction): JsonResponse
    {
        $filters = $request->validate([
            'start' => ['required_with:end', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
            'end' => ['required_with:start', 'date_format:Y-m-d', 'after_or_equal:start'],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
        ], [
            'start.required_with' => 'Isi tanggal mulai.',
            'end.required_with' => 'Isi tanggal akhir.',
            'end.after_or_equal' => 'Tanggal akhir mendahului tanggal mulai.',
        ]);
        $today = CarbonImmutable::now('Asia/Jakarta');
        $start = $filters['start'] ?? $today->startOfMonth()->toDateString();
        $end = $filters['end'] ?? $today->endOfMonth()->toDateString();
        $sessions = DB::table('work_sessions as w')
            ->whereIn('w.status', ['open', 'completed'])
            ->where('w.service_date', '>=', $start);
        if ($end !== '9999-12-31') {
            $sessions->where('w.service_date', '<', CarbonImmutable::parse($end)->addDay()->toDateString());
        }
        $actor = $request->user();
        $isDriver = $actor->role === 'driver';
        $services = DB::table('work_session_services as s');

        if ($isDriver) {
            $sessions->where('w.driver_id', $actor->driver?->id);
        } else {
            $services->where('s.passenger_id', $actor->passenger?->id);
            $sessions->whereExists((clone $services)->whereColumn('s.work_session_id', 'w.id'));
        }

        $totals = $isDriver ? (clone $sessions)->selectRaw('COUNT(w.recognized_duration_minutes) AS work_days, SUM(CAST(w.recognized_duration_minutes AS BIGINT)) AS total_minutes')->first() : null;
        $page = (clone $sessions)->select('w.service_date')->groupBy('w.service_date')
            ->orderByDesc('w.service_date')->paginate(7);
        $days = $page->getCollection()->pluck('service_date');
        $pageSessions = (clone $sessions)->whereIn('w.service_date', $days)->orderBy('w.id')->get([
            'w.id', 'w.service_date', 'w.recognized_start_at', 'w.recognized_end_at', 'w.recognized_duration_minutes',
        ]);
        $attendance = $isDriver ? $this->attendance($pageSessions, $correction) : collect();
        $trips = $this->trips($services, $pageSessions->pluck('id'));

        return response()->json(['data' => [
            'days' => $days->map(function (string $day) use ($pageSessions, $attendance, $trips): array {
                $sessionsOnDay = $pageSessions->where('service_date', $day);

                return [
                    'day' => substr($day, 0, 10),
                    'attendance' => $attendance->get($day),
                    'services' => $sessionsOnDay->flatMap(fn (object $session): Collection => $trips->get($session->id, collect()))->values()->all(),
                ];
            })->all(),
            'page_count' => $page->lastPage(),
            'total_work_days' => $totals ? (int) $totals->work_days : null,
            'total_minutes' => $totals ? (int) $totals->total_minutes : null,
        ]])->header('Cache-Control', 'no-store, private');
    }

    /**
     * @param  Collection<int, object>  $sessions
     * @return Collection<string, array<string, mixed>>
     */
    private function attendance(Collection $sessions, AttendanceCorrection $correction): Collection
    {
        $ids = $sessions->pluck('id');
        if ($ids->isEmpty()) {
            return collect();
        }

        $locations = DB::table('attendance_events')->whereIn('work_session_id', $ids)
            ->get(['work_session_id', 'event_type', 'location_snapshot'])->groupBy('work_session_id');
        $early = DB::table('early_attendance_requests')->whereIn('work_session_id', $ids)->pluck('status', 'work_session_id');
        $latestRevisions = DB::table('attendance_revisions')->whereIn('work_session_id', $ids)
            ->selectRaw('work_session_id, MAX(revision_number) AS revision_number')->groupBy('work_session_id');
        $revisions = DB::table('attendance_revisions as r')->joinSub($latestRevisions, 'latest', function (JoinClause $join): void {
            $join->on('r.work_session_id', '=', 'latest.work_session_id')->on('r.revision_number', '=', 'latest.revision_number');
        })->get(['r.work_session_id', 'r.before_start_at', 'r.before_end_at'])->keyBy('work_session_id');

        return $sessions->mapWithKeys(function (object $session) use ($locations, $early, $revisions, $correction): array {
            $events = $locations->get($session->id, collect())->keyBy('event_type');
            $revision = $revisions->get($session->id);

            return [$session->service_date => [
                ...$correction->times($session),
                'clock_in_location' => $this->locationName($events->get('clock_in')?->location_snapshot),
                'clock_out_location' => $this->locationName($events->get('clock_out')?->location_snapshot),
                'early_status' => $early->get($session->id),
                'correction' => $revision ? [
                    'previous_start_at' => $this->timestamp($revision->before_start_at),
                    'previous_end_at' => $this->timestamp($revision->before_end_at),
                ] : null,
            ]];
        });
    }

    /**
     * @param  Collection<int, int|string>  $sessionIds
     * @return Collection<int, Collection<int, array<string, mixed>>>
     */
    private function trips(Builder $query, Collection $sessionIds): Collection
    {
        if ($sessionIds->isEmpty()) {
            return collect();
        }

        $services = $query->whereIn('s.work_session_id', $sessionIds)
            ->join('work_sessions as w', 'w.id', '=', 's.work_session_id')
            ->join('drivers as d', 'd.id', '=', 'w.driver_id')
            ->join('users as driver', 'driver.id', '=', 'd.user_id')
            ->join('passengers as p', 'p.id', '=', 's.passenger_id')
            ->join('users as passenger', 'passenger.id', '=', 'p.user_id')
            ->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('boarding_exceptions as approval', 'approval.work_session_service_id', '=', 's.id')
            ->orderBy('s.phase')->orderBy('s.id')
            ->get(['s.id', 's.work_session_id', 's.phase', 's.selection_snapshot', 'driver.name as driver_name', 'passenger.name as user_name', 'v.model', 'v.plate_number', 'approval.approved_at']);
        $events = DB::table('service_events')->whereIn('work_session_service_id', $services->pluck('id'))
            ->get(['work_session_service_id', 'event_type', 'recorded_at'])->groupBy('work_session_service_id');

        return $services->groupBy('work_session_id')->map(fn (Collection $rows): Collection => $rows->map(function (object $service) use ($events): array {
            $snapshot = json_decode($service->selection_snapshot ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $times = $events->get($service->id, collect())->pluck('recorded_at', 'event_type');

            return [
                'id' => (string) $service->id,
                'phase' => $service->phase,
                'driver_name' => $snapshot['driver_name'] ?? $service->driver_name,
                'user_name' => $snapshot['user_name'] ?? $snapshot['passenger_name'] ?? $service->user_name,
                'vehicle_model' => $snapshot['model'] ?? $service->model,
                'plate_number' => $snapshot['plate_number'] ?? $service->plate_number,
                'drive_in_at' => $this->timestamp($times->get('drive_in')),
                'confirmed_at' => $this->timestamp($times->get($service->phase === 'return' ? 'user_dropped_off' : 'user_boarded')),
                'boarding_approved_at' => $this->timestamp($service->approved_at),
            ];
        }));
    }

    private function locationName(?string $snapshot): ?string
    {
        $location = json_decode($snapshot ?? '{}', true, flags: JSON_THROW_ON_ERROR);

        return $location['location']['name'] ?? $location['name'] ?? null;
    }

    private function timestamp(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toISOString();
    }
}
