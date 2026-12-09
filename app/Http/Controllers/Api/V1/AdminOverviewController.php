<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AdminOverviewResource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminOverviewController extends Controller
{
    private const array RANGE_LABELS = [
        '7d' => '7 hari terakhir',
        '14d' => '14 hari terakhir',
        '30d' => '30 hari terakhir',
        'month' => 'Bulan ini',
    ];

    private const int STANDARD_WORKDAY_MINUTES = 480;

    private const int ACTIVE_SESSIONS_LIMIT = 100;

    private const int RECENT_SESSIONS_LIMIT = 25;

    private const int ROUTE_TAB_LIMIT = 2;

    private const int RANKING_LIMIT = 5;

    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('dashboard.view'), 403, 'Akses tidak diizinkan.');

        $validated = $request->validate([
            'range' => ['nullable', 'string', Rule::in(array_keys(self::RANGE_LABELS))],
        ]);

        $range = $validated['range'] ?? '7d';
        $master = $this->masterSummary();

        return (new AdminOverviewResource([
            'drivers' => $master['drivers'],
            'active_drivers' => $master['active_drivers'],
            'inactive_drivers' => $master['inactive_drivers'],
            'users' => $master['users'],
            'active_users' => $master['active_users'],
            'vehicles' => $master['vehicles'],
            'locations' => $master['locations'],
            'master_summary' => $master['summary'],
            'updated_at' => now('UTC')->toIso8601String(),
            'operations' => $request->user()->can('attendance.view')
                ? $this->operations(CarbonImmutable::today('Asia/Jakarta'), $range)
                : null,
        ]))->response()->header('Cache-Control', 'no-store, private');
    }

    /**
     * @return array{
     *     drivers: int,
     *     active_drivers: int,
     *     inactive_drivers: int,
     *     users: int,
     *     active_users: int,
     *     vehicles: int,
     *     locations: int,
     *     summary: array{
     *         ast_locations: int,
     *         mess_locations: int,
     *         drivers_with_vehicle: int,
     *         drivers_without_vehicle: int,
     *         users_with_default_driver: int,
     *         users_without_default_driver: int,
     *         security_accounts: int,
     *         admin_accounts: int,
     *     },
     * }
     */
    private function masterSummary(): array
    {
        $driverStats = DB::table('drivers as d')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN u.role = ? AND u.is_active = ? THEN 1 END) AS active', ['driver', 1])
            ->selectRaw('COUNT(CASE WHEN d.default_vehicle_id IS NOT NULL THEN 1 END) AS with_vehicle')
            ->first();

        $passengerStats = DB::table('passengers as p')
            ->join('users as u', 'u.id', '=', 'p.user_id')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN u.role = ? AND u.is_active = ? THEN 1 END) AS active', ['user', 1])
            ->selectRaw('COUNT(CASE WHEN p.default_driver_id IS NOT NULL THEN 1 END) AS with_driver')
            ->first();

        $locationStats = DB::table('locations')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(CASE WHEN type = ? THEN 1 END) AS ast_total', ['AST'])
            ->selectRaw('COUNT(CASE WHEN type = ? THEN 1 END) AS mess_total', ['MESS'])
            ->first();

        $vehiclesTotal = (int) DB::table('vehicles')->count();

        $accountStats = DB::table('users')
            ->where('is_active', true)
            ->selectRaw('COUNT(CASE WHEN role = ? THEN 1 END) AS security_accounts', ['security'])
            ->selectRaw('COUNT(CASE WHEN role IN (?, ?) THEN 1 END) AS admin_accounts', ['it', 'ga'])
            ->first();

        $driversTotal = (int) ($driverStats->total ?? 0);
        $activeDrivers = (int) ($driverStats->active ?? 0);
        $driversWithVehicle = (int) ($driverStats->with_vehicle ?? 0);
        $usersTotal = (int) ($passengerStats->total ?? 0);
        $usersWithDriver = (int) ($passengerStats->with_driver ?? 0);

        return [
            'drivers' => $driversTotal,
            'active_drivers' => $activeDrivers,
            'inactive_drivers' => max(0, $driversTotal - $activeDrivers),
            'users' => $usersTotal,
            'active_users' => (int) ($passengerStats->active ?? 0),
            'vehicles' => $vehiclesTotal,
            'locations' => (int) ($locationStats->total ?? 0),
            'summary' => [
                'ast_locations' => (int) ($locationStats->ast_total ?? 0),
                'mess_locations' => (int) ($locationStats->mess_total ?? 0),
                'drivers_with_vehicle' => $driversWithVehicle,
                'drivers_without_vehicle' => max(0, $driversTotal - $driversWithVehicle),
                'users_with_default_driver' => $usersWithDriver,
                'users_without_default_driver' => max(0, $usersTotal - $usersWithDriver),
                'security_accounts' => (int) ($accountStats->security_accounts ?? 0),
                'admin_accounts' => (int) ($accountStats->admin_accounts ?? 0),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function operations(CarbonImmutable $today, string $range): array
    {
        [$start, $prevStart, $prevEnd] = $this->resolvePeriod($today, $range);
        $startDate = $start->toDateString();
        $todayDate = $today->toDateString();
        $yesterdayDate = $today->subDay()->toDateString();
        $nowUtc = CarbonImmutable::now('UTC');

        $daily = DB::table('work_sessions as w')
            ->leftJoin('attendance_events as cout', fn (JoinClause $join): JoinClause => $join
                ->on('cout.work_session_id', '=', 'w.id')->where('cout.event_type', 'clock_out'))
            ->whereBetween('w.service_date', [$startDate, $todayDate])
            ->select('w.service_date')
            ->selectRaw('COUNT(*) AS started, COUNT(w.recognized_end_at) AS completed')
            ->selectRaw('SUM(CASE WHEN w.recognized_end_at IS NOT NULL THEN CAST(w.recognized_duration_minutes AS BIGINT) END) AS minutes')
            ->selectRaw('COUNT(CASE WHEN w.recognized_end_at IS NOT NULL AND cout.actor_role = ? THEN 1 END) AS ast_completed', ['security'])
            ->selectRaw('COUNT(CASE WHEN w.recognized_end_at IS NOT NULL AND cout.actor_role = ? THEN 1 END) AS mess_completed', ['user'])
            ->selectRaw('COUNT(CASE WHEN w.recognized_end_at IS NOT NULL AND cout.id IS NULL THEN 1 END) AS manual_completed')
            ->groupBy('w.service_date')
            ->get()
            ->keyBy(fn (object $day): string => substr((string) $day->service_date, 0, 10));

        $days = [];
        $startedPeriod = 0;
        $completedPeriod = 0;
        $workMinutes = 0;
        $astCompleted = 0;
        $messCompleted = 0;
        $manualCompleted = 0;

        for ($date = $start; $date <= $today; $date = $date->addDay()) {
            $label = $date->toDateString();
            $day = $daily->get($label);
            $started = (int) ($day->started ?? 0);
            $completed = (int) ($day->completed ?? 0);
            $minutes = isset($day->minutes) ? (int) $day->minutes : null;
            $ast = (int) ($day->ast_completed ?? 0);
            $mess = (int) ($day->mess_completed ?? 0);
            $manual = (int) ($day->manual_completed ?? 0);

            $startedPeriod += $started;
            $completedPeriod += $completed;
            $workMinutes += $minutes ?? 0;
            $astCompleted += $ast;
            $messCompleted += $mess;
            $manualCompleted += $manual;

            $days[] = [
                'date' => $label,
                'started' => $started,
                'completed' => $completed,
                'minutes' => $minutes,
                'ast_completed' => $ast,
                'mess_completed' => $mess,
                'manual_completed' => $manual,
            ];
        }

        $previous = DB::table('work_sessions as w')
            ->leftJoin('attendance_events as cout', fn (JoinClause $join): JoinClause => $join
                ->on('cout.work_session_id', '=', 'w.id')->where('cout.event_type', 'clock_out'))
            ->whereBetween('w.service_date', [$prevStart->toDateString(), $prevEnd->toDateString()])
            ->selectRaw('COUNT(*) AS started, COUNT(w.recognized_end_at) AS completed')
            ->selectRaw('SUM(CASE WHEN w.recognized_end_at IS NOT NULL THEN CAST(w.recognized_duration_minutes AS BIGINT) END) AS minutes')
            ->selectRaw('COUNT(CASE WHEN w.recognized_end_at IS NOT NULL AND cout.actor_role = ? THEN 1 END) AS ast_completed', ['security'])
            ->selectRaw('COUNT(CASE WHEN w.recognized_end_at IS NOT NULL AND cout.actor_role = ? THEN 1 END) AS mess_completed', ['user'])
            ->first();

        $prevStarted = (int) ($previous->started ?? 0);
        $prevCompleted = (int) ($previous->completed ?? 0);
        $prevMinutes = (int) ($previous->minutes ?? 0);

        $todayRow = $daily->get($todayDate);
        $yesterdayRow = $daily->get($yesterdayDate);
        if ($yesterdayRow === null && $yesterdayDate < $startDate) {
            $yesterdayRow = DB::table('work_sessions')
                ->where('service_date', $yesterdayDate)
                ->selectRaw('COUNT(*) AS started, COUNT(recognized_end_at) AS completed')
                ->first();
        }

        $openRows = DB::table('work_sessions as w')
            ->join('drivers as d', 'd.id', '=', 'w.driver_id')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->leftJoin('vehicles as dv', 'dv.id', '=', 'd.default_vehicle_id')
            ->leftJoin('attendance_events as cin', fn (JoinClause $join): JoinClause => $join
                ->on('cin.work_session_id', '=', 'w.id')->where('cin.event_type', 'clock_in'))
            ->leftJoin('return_assignments as a', fn (JoinClause $join): JoinClause => $join
                ->on('a.work_session_id', '=', 'w.id')->whereNull('a.superseded_at'))
            ->whereNull('w.recognized_end_at')
            ->select([
                'w.id',
                'w.service_date',
                'w.recognized_start_at',
                'u.name as driver_name',
                'u.nik as driver_nik',
                'dv.plate_number as default_plate_number',
                'dv.brand as default_vehicle_brand',
                'dv.model as default_vehicle_model',
                'cin.recorded_at as clock_in_at',
                'cin.location_name as clock_in_location',
                'cin.location_type as clock_in_location_type',
                'a.destination_type',
                'a.selection_snapshot',
            ])
            ->orderBy('w.service_date')
            ->orderBy('w.recognized_start_at')
            ->orderBy('w.id')
            ->get();

        $openTotal = 0;
        $openWorking = 0;
        $openWaitingUser = 0;
        $openWaitingSecurity = 0;
        $openPreviousDays = 0;

        $activeSessions = [];
        $activeRoutes = [];

        foreach ($openRows as $row) {
            $openTotal++;
            $serviceDate = substr((string) $row->service_date, 0, 10);
            $needsReview = $serviceDate < $todayDate;
            if ($needsReview) {
                $openPreviousDays++;
            }

            $startAt = CarbonImmutable::parse((string) $row->recognized_start_at, 'UTC');
            $elapsedMinutes = $nowUtc->gt($startAt)
                ? intdiv((int) $startAt->diffInMicroseconds($nowUtc), 60_000_000)
                : 0;

            $destination = $row->destination_type;
            $snapshot = $this->decodeSnapshot($row->selection_snapshot);

            $plateNumber = $snapshot['plate_number'] ?? $row->default_plate_number;
            $vehicleLabel = $snapshot['model'] ?? trim(implode(' ', array_filter([
                $row->default_vehicle_brand,
                $row->default_vehicle_model,
            ]))) ?: null;

            $clockOutBy = match ($destination) {
                'AST' => 'Security',
                'MESS' => $snapshot['user_name'] ?? 'User',
                default => null,
            };

            if ($destination === 'AST') {
                $status = 'waiting_security';
                $openWaitingSecurity++;
            } elseif ($destination === 'MESS') {
                $status = 'waiting_user';
                $openWaitingUser++;
            } else {
                $status = 'working';
                $openWorking++;
            }

            $clockInAtIso = $row->clock_in_at !== null
                ? CarbonImmutable::parse((string) $row->clock_in_at, 'UTC')->toISOString()
                : $startAt->toISOString();

            $activeSessions[] = [
                'id' => (string) $row->id,
                'service_date' => $serviceDate,
                'driver_name' => (string) $row->driver_name,
                'driver_nik' => (string) $row->driver_nik,
                'vehicle_label' => $vehicleLabel,
                'plate_number' => $plateNumber,
                'clock_in_at' => $clockInAtIso,
                'clock_in_location' => $row->clock_in_location,
                'clock_out_at' => null,
                'clock_out_location' => null,
                'status' => $status,
                'destination_type' => $destination,
                'clock_out_by' => $clockOutBy,
                'duration_minutes' => $elapsedMinutes,
                'progress_percent' => min(100, (int) round(($elapsedMinutes / self::STANDARD_WORKDAY_MINUTES) * 100)),
            ];

            $activeRoutes[] = [
                'id' => (string) $row->id,
                'service_date' => $serviceDate,
                'driver_name' => (string) $row->driver_name,
                'plate_number' => $plateNumber,
                'clock_in_location' => $row->clock_in_location,
                'clock_in_at' => $clockInAtIso,
                'destination_type' => $destination,
                'destination_label' => match ($destination) {
                    'AST' => 'Security · AST',
                    'MESS' => ($snapshot['user_name'] ?? 'User').' · MESS',
                    default => 'Sedang bertugas di lapangan',
                },
                'clock_out_location' => null,
                'clock_out_at' => null,
                'duration_minutes' => $elapsedMinutes,
            ];
        }

        $activeRoutes = array_slice(array_reverse($activeRoutes), 0, self::ROUTE_TAB_LIMIT);
        $recentSessions = $this->recentSessions($startDate, $todayDate, $nowUtc);
        $completedRoutes = array_slice(
            array_values(array_filter(
                $recentSessions,
                static fn (array $item): bool => $item['status'] === 'completed'
            )),
            0,
            self::ROUTE_TAB_LIMIT
        );

        $avgDuration = $completedPeriod > 0 ? (int) round($workMinutes / $completedPeriod) : null;
        $openInPeriod = max(0, $startedPeriod - $completedPeriod);

        return [
            'range' => $range,
            'range_label' => self::RANGE_LABELS[$range],
            'period_start' => $startDate,
            'period_end' => $todayDate,
            'open_sessions' => [
                'total' => $openTotal,
                'working' => $openWorking,
                'waiting_user' => $openWaitingUser,
                'waiting_security' => $openWaitingSecurity,
                'previous_days' => $openPreviousDays,
            ],
            'started_today' => (int) ($todayRow->started ?? 0),
            'completed_today' => (int) ($todayRow->completed ?? 0),
            'completed_today_minutes' => (int) ($todayRow->minutes ?? 0),
            'completed_yesterday' => (int) ($yesterdayRow->completed ?? 0),
            'started_period' => $startedPeriod,
            'completed_period' => $completedPeriod,
            'previous_started_period' => $prevStarted,
            'previous_completed_period' => $prevCompleted,
            'work_minutes' => $workMinutes,
            'previous_work_minutes' => $prevMinutes,
            'avg_duration_minutes' => $avgDuration,
            'work_minutes_delta_pct' => $this->percentageDelta($workMinutes, $prevMinutes),
            'distribution' => [
                'total' => $startedPeriod,
                'ast_completed' => $astCompleted,
                'mess_completed' => $messCompleted,
                'manual_completed' => $manualCompleted,
                'open_in_period' => $openInPeriod,
            ],
            'days' => $days,
            'top_drivers' => $this->topDrivers($startDate, $todayDate),
            'top_locations' => $this->topLocations($startDate, $todayDate),
            'routes' => [
                'active' => $activeRoutes,
                'completed' => array_map(static fn (array $item): array => [
                    'id' => $item['id'],
                    'service_date' => $item['service_date'],
                    'driver_name' => $item['driver_name'],
                    'plate_number' => $item['plate_number'],
                    'clock_in_location' => $item['clock_in_location'],
                    'clock_in_at' => $item['clock_in_at'],
                    'destination_type' => $item['destination_type'],
                    'destination_label' => match ($item['destination_type']) {
                        'AST' => 'Security · AST',
                        'MESS' => ($item['clock_out_by'] ?? 'User').' · MESS',
                        default => 'Absensi selesai',
                    },
                    'clock_out_location' => $item['clock_out_location'],
                    'clock_out_at' => $item['clock_out_at'],
                    'duration_minutes' => $item['duration_minutes'],
                ], $completedRoutes),
            ],
            'active_sessions' => array_slice($activeSessions, 0, self::ACTIVE_SESSIONS_LIMIT),
            'recent_sessions' => $recentSessions,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function topDrivers(string $startDate, string $endDate): array
    {
        $rows = DB::table('work_sessions as w')
            ->join('drivers as d', 'd.id', '=', 'w.driver_id')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->leftJoin('vehicles as dv', 'dv.id', '=', 'd.default_vehicle_id')
            ->whereBetween('w.service_date', [$startDate, $endDate])
            ->select([
                'd.id as driver_id',
                'u.name',
                'u.nik',
                'dv.plate_number',
                'dv.brand',
                'dv.model',
            ])
            ->selectRaw('COUNT(*) AS sessions_count')
            ->selectRaw('COUNT(w.recognized_end_at) AS completed_count')
            ->selectRaw('SUM(CASE WHEN w.recognized_end_at IS NOT NULL THEN CAST(w.recognized_duration_minutes AS BIGINT) ELSE 0 END) AS total_minutes')
            ->groupBy(['d.id', 'u.name', 'u.nik', 'dv.plate_number', 'dv.brand', 'dv.model'])
            ->orderByDesc('total_minutes')
            ->orderByDesc('sessions_count')
            ->orderBy('u.name')
            ->limit(self::RANKING_LIMIT)
            ->get();

        $drivers = [];
        foreach ($rows as $row) {
            $vehicleLabel = trim(implode(' ', array_filter([$row->brand, $row->model]))) ?: null;
            $drivers[] = [
                'driver_id' => (string) $row->driver_id,
                'name' => (string) $row->name,
                'nik' => (string) $row->nik,
                'plate_number' => $row->plate_number,
                'vehicle_label' => $vehicleLabel,
                'sessions_count' => (int) $row->sessions_count,
                'completed_count' => (int) $row->completed_count,
                'total_minutes' => (int) ($row->total_minutes ?? 0),
            ];
        }

        return $drivers;
    }

    /** @return array<int, array<string, mixed>> */
    private function topLocations(string $startDate, string $endDate): array
    {
        $rows = DB::table('attendance_events as e')
            ->join('work_sessions as w', 'w.id', '=', 'e.work_session_id')
            ->join('locations as l', 'l.id', '=', 'e.location_id')
            ->whereBetween('w.service_date', [$startDate, $endDate])
            ->select(['l.id as location_id', 'l.name', 'l.type'])
            ->selectRaw('COUNT(*) AS events_count')
            ->selectRaw('COUNT(CASE WHEN e.event_type = ? THEN 1 END) AS clock_in_count', ['clock_in'])
            ->selectRaw('COUNT(CASE WHEN e.event_type = ? THEN 1 END) AS clock_out_count', ['clock_out'])
            ->groupBy(['l.id', 'l.name', 'l.type'])
            ->orderByDesc('events_count')
            ->orderBy('l.name')
            ->limit(self::RANKING_LIMIT)
            ->get();

        $totalEvents = (int) DB::table('attendance_events as e')
            ->join('work_sessions as w', 'w.id', '=', 'e.work_session_id')
            ->whereBetween('w.service_date', [$startDate, $endDate])
            ->count();

        $locations = [];
        foreach ($rows as $row) {
            $count = (int) $row->events_count;
            $locations[] = [
                'location_id' => (string) $row->location_id,
                'name' => (string) $row->name,
                'type' => (string) $row->type,
                'events_count' => $count,
                'clock_in_count' => (int) $row->clock_in_count,
                'clock_out_count' => (int) $row->clock_out_count,
                'share_percent' => $totalEvents > 0 ? round(($count / $totalEvents) * 100, 1) : 0.0,
            ];
        }

        return $locations;
    }

    /** @return array<int, array<string, mixed>> */
    private function recentSessions(string $startDate, string $endDate, CarbonImmutable $nowUtc): array
    {
        $rows = DB::table('work_sessions as w')
            ->join('drivers as d', 'd.id', '=', 'w.driver_id')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->leftJoin('vehicles as dv', 'dv.id', '=', 'd.default_vehicle_id')
            ->leftJoin('attendance_events as cin', fn (JoinClause $join): JoinClause => $join
                ->on('cin.work_session_id', '=', 'w.id')->where('cin.event_type', 'clock_in'))
            ->leftJoin('attendance_events as cout', fn (JoinClause $join): JoinClause => $join
                ->on('cout.work_session_id', '=', 'w.id')->where('cout.event_type', 'clock_out'))
            ->leftJoin('return_assignments as a', fn (JoinClause $join): JoinClause => $join
                ->on('a.work_session_id', '=', 'w.id')->whereNull('a.superseded_at'))
            ->whereBetween('w.service_date', [$startDate, $endDate])
            ->select([
                'w.id',
                'w.service_date',
                'w.recognized_start_at',
                'w.recognized_end_at',
                'w.recognized_duration_minutes',
                'u.name as driver_name',
                'u.nik as driver_nik',
                'dv.plate_number as default_plate_number',
                'dv.brand as default_vehicle_brand',
                'dv.model as default_vehicle_model',
                'cin.recorded_at as clock_in_at',
                'cin.location_name as clock_in_location',
                'cout.recorded_at as clock_out_at',
                'cout.location_name as clock_out_location',
                'cout.actor_role as clock_out_actor_role',
                'a.destination_type',
                'a.selection_snapshot',
            ])
            ->orderByDesc('w.service_date')
            ->orderByDesc('w.recognized_start_at')
            ->orderByDesc('w.id')
            ->limit(self::RECENT_SESSIONS_LIMIT)
            ->get();

        $sessions = [];
        foreach ($rows as $row) {
            $snapshot = $this->decodeSnapshot($row->selection_snapshot);
            $plateNumber = $snapshot['plate_number'] ?? $row->default_plate_number;
            $vehicleLabel = $snapshot['model'] ?? trim(implode(' ', array_filter([
                $row->default_vehicle_brand,
                $row->default_vehicle_model,
            ]))) ?: null;

            $isCompleted = $row->recognized_end_at !== null;
            $destination = $row->destination_type;
            if ($destination === null && $row->clock_out_actor_role === 'security') {
                $destination = 'AST';
            } elseif ($destination === null && $row->clock_out_actor_role === 'user') {
                $destination = 'MESS';
            }

            $clockOutBy = match ($destination) {
                'AST' => 'Security',
                'MESS' => $snapshot['user_name'] ?? 'User',
                default => null,
            };

            $status = $isCompleted
                ? 'completed'
                : match ($destination) {
                    'AST' => 'waiting_security',
                    'MESS' => 'waiting_user',
                    default => 'working',
                };

            $startAt = CarbonImmutable::parse((string) $row->recognized_start_at, 'UTC');
            $durationMinutes = $isCompleted
                ? (int) ($row->recognized_duration_minutes ?? 0)
                : ($nowUtc->gt($startAt) ? intdiv((int) $startAt->diffInMicroseconds($nowUtc), 60_000_000) : 0);

            $sessions[] = [
                'id' => (string) $row->id,
                'service_date' => substr((string) $row->service_date, 0, 10),
                'driver_name' => (string) $row->driver_name,
                'driver_nik' => (string) $row->driver_nik,
                'vehicle_label' => $vehicleLabel,
                'plate_number' => $plateNumber,
                'clock_in_at' => CarbonImmutable::parse((string) ($row->clock_in_at ?? $row->recognized_start_at), 'UTC')->toISOString(),
                'clock_in_location' => $row->clock_in_location,
                'clock_out_at' => $isCompleted
                    ? CarbonImmutable::parse((string) ($row->clock_out_at ?? $row->recognized_end_at), 'UTC')->toISOString()
                    : null,
                'clock_out_location' => $row->clock_out_location,
                'status' => $status,
                'destination_type' => $destination,
                'clock_out_by' => $clockOutBy,
                'duration_minutes' => $durationMinutes,
                'progress_percent' => min(100, (int) round(($durationMinutes / self::STANDARD_WORKDAY_MINUTES) * 100)),
            ];
        }

        return $sessions;
    }

    /** @return array{CarbonImmutable, CarbonImmutable, CarbonImmutable} */
    private function resolvePeriod(CarbonImmutable $today, string $range): array
    {
        if ($range === 'month') {
            $start = $today->startOfMonth();
            $prevStart = $today->subMonthNoOverflow()->startOfMonth();
            $prevEnd = $prevStart->addDays($today->day - 1);
            $prevMonthLast = $prevStart->endOfMonth()->startOfDay();
            if ($prevEnd->gt($prevMonthLast)) {
                $prevEnd = $prevMonthLast;
            }

            return [$start, $prevStart, $prevEnd];
        }

        $spanDays = match ($range) {
            '14d' => 14,
            '30d' => 30,
            default => 7,
        };

        $start = $today->subDays($spanDays - 1);
        $prevEnd = $start->subDay();
        $prevStart = $prevEnd->subDays($spanDays - 1);

        return [$start, $prevStart, $prevEnd];
    }

    /** @return array<string, mixed> */
    private function decodeSnapshot(?string $snapshot): array
    {
        if ($snapshot === null || $snapshot === '') {
            return [];
        }

        $decoded = json_decode($snapshot, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function percentageDelta(int|float $current, int|float $previous): ?float
    {
        if ($previous <= 0) {
            return null;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }
}
