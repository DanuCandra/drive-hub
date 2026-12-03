<?php

namespace Database\Seeders;

use App\Geofence;
use App\ReturnAttendanceComparison;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AttendanceReportYearSeeder extends Seeder
{
    public function run(ReturnAttendanceComparison $comparison, Geofence $geofence): void
    {
        DevelopmentSeeder::ensureAllowed();
        $this->call(DevelopmentSeeder::class);

        $now = CarbonImmutable::now('Asia/Jakarta');
        $today = $now->startOfDay();
        $locations = DB::table('locations')->get()->keyBy('id');
        $astSites = $locations->where('type', 'AST')->sortBy('code')->values();
        $comparisonLocations = $comparison->locations();
        $drivers = DB::table('drivers as d')->join('users as u', 'u.id', '=', 'd.user_id')
            ->join('vehicles as v', 'v.id', '=', 'd.default_vehicle_id')->orderBy('u.nik')
            ->get(['d.id', 'd.user_id', 'u.name', 'v.id as vehicle_id', 'v.brand', 'v.model', 'v.plate_number']);
        $usersByDriver = DB::table('passengers as p')->join('users as u', 'u.id', '=', 'p.user_id')
            ->leftJoin('service_standards as s', 's.passenger_id', '=', 'p.id')->orderBy('u.nik')
            ->get(['p.*', 'u.name', 'u.nik', 's.outbound_minutes', 's.return_minutes'])->groupBy('default_driver_id');
        $staffId = DevelopmentSeeder::id('users', ['nik' => 'GA001']);

        for ($day = $today->subYearNoOverflow(); $day->lte($today); $day = $day->addDay()) {
            if ($day->isSunday()) {
                continue;
            }

            DB::transaction(function () use ($day, $today, $now, $drivers, $usersByDriver, $locations, $astSites, $comparison, $comparisonLocations, $geofence, $staffId): void {
                $existing = DB::table('work_sessions')->where('service_date', $day->toDateString())->pluck('driver_id')->flip();
                foreach ($drivers as $index => $driver) {
                    $variation = $day->dayOfYear * 17 + $index * 11;
                    if ($existing->has($driver->id) || ($day->isSaturday() && $variation % 5 !== 0)) {
                        continue;
                    }

                    $users = $usersByDriver->get($driver->id, collect());
                    if ($users->isEmpty()) {
                        continue;
                    }
                    $departureUser = $users[$variation % $users->count()];
                    $returnUser = $variation % 5 === 0 ? $users[($variation + 1) % $users->count()] : $departureUser;
                    $origin = $departureUser->default_origin_type === 'MESS'
                        ? $locations->get($departureUser->mess_location_id)
                        : $astSites[$index % $astSites->count()];
                    $destination = $returnUser->default_origin_type === 'MESS'
                        ? $locations->get($returnUser->mess_location_id)
                        : $astSites[($index + (int) ($variation % 6 === 0)) % $astSites->count()];
                    $dropoffAt = ($day->equalTo($today) ? $day->setTime(11, 0) : $day->setTime(16, 0))->addMinutes($variation % 105);
                    $isMess = $destination->type === 'MESS';
                    $deviations = $isMess ? [0, 2, 4, 7, 15, 24, 33, 41] : [-10, -4, 0, 3, 5, 9, 18, 27];
                    $standardReturn = $isMess ? 0 : (int) $returnUser->return_minutes;
                    $end = $dropoffAt->addMinutes(max(0, $standardReturn + $deviations[$variation % count($deviations)]));
                    if ($end->gt($now)) {
                        continue;
                    }

                    $standardStart = $this->onDay($day, $origin->clock_in_time);
                    $start = $standardStart->addMinutes([-12, -8, -5, 0, 4, 8, 14][$variation % 7]);
                    $calculatedStart = $start->max($standardStart);
                    $corrected = $start->gt($standardStart) && $variation % 13 === 0 && $end->addMinutes(15)->lte($now);
                    $recognizedStart = $corrected ? $standardStart : $calculatedStart;
                    $sessionId = DB::table('work_sessions')->insertGetId([
                        'driver_id' => $driver->id, 'service_date' => $day->toDateString(), 'timezone' => 'Asia/Jakarta',
                        'status' => 'completed', 'review_status' => $corrected ? 'reviewed' : 'clear', 'created_by_user_id' => $driver->user_id,
                        'standard_start_at' => $this->utc($standardStart), 'calculated_start_at' => $this->utc($calculatedStart),
                        'calculated_end_at' => $this->utc($end), 'calculated_duration_minutes' => (int) $calculatedStart->diffInMinutes($end),
                        'recognized_start_at' => $this->utc($recognizedStart), 'recognized_end_at' => $this->utc($end),
                        'recognized_duration_minutes' => (int) $recognizedStart->diffInMinutes($end), 'calculated_at' => $this->utc($end),
                        'lock_version' => $corrected ? 7 : 6, 'created_at' => $this->utc($start), 'updated_at' => $this->utc($end),
                    ]);

                    $clockIn = $this->attendance($sessionId, $driver, 'clock_in', $origin, $start, $variation, $geofence);
                    $pickup = $this->onDay($day, $departureUser->pickup_time);
                    $planned = $pickup->subMinutes((int) $departureUser->outbound_minutes);
                    $departureAt = $planned->max($start->addMinute());
                    $boardedAt = $pickup->addMinutes($variation % 7)->max($departureAt->addMinutes($origin->type === 'MESS' ? 1 : max(2, (int) $departureUser->outbound_minutes)));
                    $this->service($sessionId, 'departure', $driver, $departureUser, $origin, $departureAt, $boardedAt, $variation, $pickup, $planned);
                    $returnAt = $dropoffAt->subMinutes(max(12, $standardReturn) + $variation % 12);
                    [$returnService, $dropoff] = $this->service($sessionId, 'return', $driver, $returnUser, $destination, $returnAt, $dropoffAt, $variation);
                    $clockOut = $this->attendance($sessionId, $driver, 'clock_out', $destination, $end, $variation + 3, $geofence);
                    $capture = $comparison->capture($returnService, $dropoff, $clockOut);
                    $snapshot = ['method' => 'manual_geofence', 'clock_in_location' => json_decode($clockIn->location_snapshot, true, flags: JSON_THROW_ON_ERROR), 'return_comparison' => $capture];
                    $session = (object) ['status' => 'completed', 'calculation_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)];
                    $result = $comparison->evaluate($session, $returnService, $dropoff, $clockOut, $comparisonLocations);
                    $this->saveAssessment($sessionId, $driver, $staffId, $result, $start, $recognizedStart, $calculatedStart, $end, $corrected);
                    DB::table('work_sessions')->where('id', $sessionId)->update([
                        'calculation_snapshot' => $session->calculation_snapshot,
                        'review_status' => $corrected ? 'reviewed' : ($result['needs_attention'] ? 'needs_review' : 'clear'),
                        'updated_at' => $this->utc($corrected ? $end->addMinutes(15) : $end),
                    ]);
                }
            });
        }
    }

    private function attendance(int $sessionId, object $driver, string $type, object $location, CarbonImmutable $time, int $variation, Geofence $geofence): object
    {
        $gps = $this->gps($location, $time, $variation);
        $snapshot = ['status' => 'inside', 'location' => (array) $location];
        $event = $this->event($type, (int) $driver->user_id, $time, $gps) + [
            'work_session_id' => $sessionId, 'location_id' => $location->id,
            'distance_meters' => round($geofence->distance($gps['latitude'], $gps['longitude'], (float) $location->latitude, (float) $location->longitude), 2),
            'radius_meters_snapshot' => $location->radius_meters, 'location_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
        ];

        return (object) ($event + ['id' => DB::table('attendance_events')->insertGetId($event)]);
    }

    /** @return array{object, object} */
    private function service(int $sessionId, string $phase, object $driver, object $user, object $location, CarbonImmutable $selected, CarbonImmutable $confirmed, int $variation, ?CarbonImmutable $pickup = null, ?CarbonImmutable $planned = null): array
    {
        $selection = [
            'user_name' => $user->name, 'user_nik' => $user->nik, 'driver_name' => $driver->name,
            'plate_number' => $driver->plate_number, 'brand' => $driver->brand, 'model' => $driver->model,
            'origin_type' => $user->default_origin_type, 'mess_location_id' => $user->mess_location_id,
            'mess_name' => $location->type === 'MESS' ? $location->name : null, 'pickup_time' => $user->pickup_time,
            'outbound_minutes' => $user->outbound_minutes, 'expected_departure_at' => $planned?->toISOString(),
            'return_minutes' => $user->return_minutes,
        ];
        $service = [
            'work_session_id' => $sessionId, 'phase' => $phase, 'passenger_id' => $user->id, 'vehicle_id' => $driver->vehicle_id,
            'origin_type' => $user->default_origin_type, 'selected_by_user_id' => $driver->user_id, 'selected_at' => $this->utc($selected),
            'expected_pickup_at' => $pickup === null ? null : $this->utc($pickup), 'selection_snapshot' => json_encode($selection, JSON_THROW_ON_ERROR),
            'created_at' => $this->utc($selected), 'updated_at' => $this->utc($confirmed),
        ];
        $serviceId = DB::table('work_session_services')->insertGetId($service);
        $driveIn = $this->gps($location, $selected, $variation + 2, $phase === 'return' ? 0.0025 : 0);
        $userPosition = $this->gps($location, $confirmed, $variation + 5, $location->type === 'AST' ? 0.006 + ($user->id % 5) * 0.002 : 0);
        $confirmation = $this->event($phase === 'return' ? 'user_dropped_off' : 'user_boarded', (int) $user->user_id, $confirmed, $userPosition) + ['work_session_service_id' => $serviceId];
        DB::table('service_events')->insert($this->event('drive_in', (int) $driver->user_id, $selected, $driveIn) + ['work_session_service_id' => $serviceId]);
        $confirmationId = DB::table('service_events')->insertGetId($confirmation);

        return [(object) ($service + ['id' => $serviceId]), (object) ($confirmation + ['id' => $confirmationId])];
    }

    /** @param array{latitude: float, longitude: float, accuracy_meters: int, location_captured_at: string} $gps
     * @return array<string, mixed>
     */
    private function event(string $type, int $actorId, CarbonImmutable $time, array $gps): array
    {
        return [
            'event_type' => $type, 'recorded_by_user_id' => $actorId, 'idempotency_key' => (string) Str::uuid(),
            'recorded_at' => $this->utc($time), 'received_at' => $this->utc($time), ...$gps,
            'recorded_offline' => false, 'created_at' => $this->utc($time),
        ];
    }

    /** @return array{latitude: float, longitude: float, accuracy_meters: int, location_captured_at: string} */
    private function gps(object $location, CarbonImmutable $time, int $variation, float $offset = 0): array
    {
        return [
            'latitude' => round((float) $location->latitude + $offset + ($variation % 9 - 4) * 0.00004, 7),
            'longitude' => round((float) $location->longitude + $offset / 2 + ($variation % 7 - 3) * 0.00004, 7),
            'accuracy_meters' => 5 + $variation % 13, 'location_captured_at' => $this->utc($time),
        ];
    }

    /** @param array<string, mixed> $result */
    private function saveAssessment(int $sessionId, object $driver, int $staffId, array $result, CarbonImmutable $start, CarbonImmutable $recognizedStart, CarbonImmutable $calculatedStart, CarbonImmutable $end, bool $corrected): void
    {
        if ($result['needs_attention']) {
            DB::table('attendance_flags')->insert([
                'work_session_id' => $sessionId, 'code' => 'return_duration_deviation', 'phase' => 'return', 'severity' => 'warning', 'status' => 'open',
                'actual_minutes' => $result['actual_minutes'], 'standard_minutes' => $result['standard_minutes'],
                'deviation_minutes' => $result['deviation_minutes'], 'tolerance_minutes' => $result['tolerance_minutes'],
                'detected_at' => $this->utc($end), 'created_at' => $this->utc($end), 'updated_at' => $this->utc($end),
            ]);
            DB::table('attendance_notes')->insert([
                'work_session_id' => $sessionId, 'author_user_id' => $driver->user_id, 'phase' => 'return',
                'body' => $result['basis'] === 'MESS' ? 'Kendaraan dirapikan sebelum absen pulang.' : 'Perjalanan kembali terhambat antrean lalu lintas.',
                'created_at' => $this->utc($end),
            ]);
        }

        if ($corrected) {
            $revisedAt = $this->utc($end->addMinutes(15));
            DB::table('attendance_notes')->insert([
                'work_session_id' => $sessionId, 'author_user_id' => $driver->user_id, 'phase' => 'departure',
                'body' => 'Sudah standby pada jam standar. Absensi masuk terlambat dicatat.', 'created_at' => $this->utc($start),
            ]);
            DB::table('attendance_revisions')->insert([
                'work_session_id' => $sessionId, 'revision_number' => 1, 'revised_by_user_id' => $staffId,
                'before_start_at' => $this->utc($calculatedStart), 'before_end_at' => $this->utc($end),
                'before_duration_minutes' => (int) $calculatedStart->diffInMinutes($end),
                'after_start_at' => $this->utc($recognizedStart), 'after_end_at' => $this->utc($end),
                'after_duration_minutes' => (int) $recognizedStart->diffInMinutes($end),
                'notes' => 'Jam masuk disesuaikan setelah pengecekan jadwal.', 'revised_at' => $revisedAt,
            ]);
        }
    }

    private function onDay(CarbonImmutable $day, string $time): CarbonImmutable
    {
        return $day->setTimeFromTimeString(substr($time, 0, 8));
    }

    private function utc(CarbonImmutable $time): string
    {
        return $time->utc()->format('Y-m-d H:i:s.u');
    }
}
