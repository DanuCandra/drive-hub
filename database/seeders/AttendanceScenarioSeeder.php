<?php

namespace Database\Seeders;

use App\Models\WorkSession;
use App\ReturnAttendanceComparison;
use App\ReturnAttendancePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AttendanceScenarioSeeder extends Seeder
{
    public function run(): void
    {
        DevelopmentSeeder::ensureAllowed();

        DB::transaction(function (): void {
            $today = CarbonImmutable::today('Asia/Jakarta');
            $cases = [
                ['code' => 'normal_ast', 'driver' => 'DRV001', 'date' => $today->subDay(), 'in' => '05:15', 'out' => '17:30'],
                ['code' => 'late_ast', 'driver' => 'DRV002', 'date' => $today->subDay(), 'in' => '05:45', 'out' => '17:30'],
                ['code' => 'normal_mess', 'driver' => 'DRV003', 'date' => $today->subDay(), 'in' => '05:50', 'out' => '17:00'],
                ['code' => 'late_return', 'driver' => 'DRV004', 'date' => $today->subDay(), 'in' => '05:25', 'out' => '18:00', 'deviation' => 30],
                ['code' => 'early_pending', 'driver' => 'DRV005', 'date' => $today->subDay(), 'in' => '05:30', 'out' => '17:00'],
                ['code' => 'early_approved', 'driver' => 'DRV006', 'date' => $today->subDays(2), 'in' => '05:00', 'out' => '17:30'],
                ['code' => 'corrected_start', 'driver' => 'DRV007', 'date' => $today->subDays(2), 'in' => '05:45', 'out' => '17:30'],
                ['code' => 'missing_confirmation', 'driver' => 'DRV008', 'date' => $today->subDays(2), 'in' => '05:25', 'out' => '17:30'],
                ['code' => 'offline_synced', 'driver' => 'DRV009', 'date' => $today->subDays(3), 'in' => '05:30', 'out' => '17:30'],
                ['code' => 'different_clock_out', 'driver' => 'DRV010', 'date' => $today->subDays(3), 'in' => '06:00', 'out' => '17:00', 'return_location' => 'AST1'],
                ['code' => 'not_clocked_out', 'driver' => 'DRV011', 'date' => $today->subDay(), 'in' => '06:00', 'out' => null],
                ['code' => 'previous_month', 'driver' => 'DRV012', 'date' => $today->startOfMonth()->subDay(), 'in' => '06:00', 'out' => '17:00'],
                ['code' => 'different_return_user', 'driver' => 'DRV013', 'date' => $today->subDays(4), 'in' => '05:30', 'out' => '17:30', 'return_user' => 'USR006'],
                ['code' => 'early_return', 'driver' => 'DRV014', 'date' => $today->subDays(4), 'in' => '05:30', 'out' => '17:05', 'deviation' => -25, 'return_user' => 'USR011'],
                ['code' => 'reasonable_delay', 'driver' => 'DRV015', 'date' => $today->subDays(5), 'in' => '05:30', 'out' => '18:00', 'deviation' => 60],
            ];

            foreach ($cases as $case) {
                $this->seedCase($case);
            }
        });
    }

    /** @param array{code: string, driver: string, date: CarbonImmutable, in: string, out: ?string, deviation?: int, return_location?: string, return_user?: string} $case */
    private function seedCase(array $case): void
    {
        $driverAccount = DB::table('users')->where('nik', $case['driver'])->firstOrFail();
        $driver = DB::table('drivers')->where('user_id', $driverAccount->id)->firstOrFail();
        $date = $case['date']->toDateString();

        if (DB::table('work_sessions')->where('driver_id', $driver->id)->where('service_date', $date)->exists()) {
            return;
        }

        $passenger = DB::table('passengers')->where('default_driver_id', $driver->id)->orderBy('id')->firstOrFail();
        $returnPassenger = isset($case['return_user'])
            ? DB::table('passengers')->where('user_id', DevelopmentSeeder::id('users', ['nik' => $case['return_user']]))->firstOrFail()
            : $passenger;
        $originId = $passenger->default_origin_type === 'MESS'
            ? $passenger->mess_location_id
            : DevelopmentSeeder::id('locations', ['code' => 'AST1']);
        $origin = DB::table('locations')->where('id', $originId)->firstOrFail();
        $returnId = isset($case['return_location'])
            ? DevelopmentSeeder::id('locations', ['code' => $case['return_location']])
            : $originId;
        $returnLocation = DB::table('locations')->where('id', $returnId)->firstOrFail();
        $staffId = DevelopmentSeeder::id('users', ['nik' => 'GA001']);
        $policyId = DevelopmentSeeder::record('attendance_policies', ['code' => 'SEED-SCENARIOS'], [
            'return_late_tolerance_minutes' => 15, 'updated_by_user_id' => $staffId,
        ]);
        $policy = DB::table('attendance_policies')->where('id', $policyId)->firstOrFail();
        $start = $this->at($date, $case['in']);
        $standardStart = $this->at($date, substr($origin->clock_in_time, 0, 8), $origin->timezone);
        $calculatedStart = $start->greaterThan($standardStart) ? $start : $standardStart;
        $end = $case['out'] === null ? null : $this->at($date, $case['out']);
        $earlyApproved = $case['code'] === 'early_approved';

        if ($earlyApproved) {
            $calculatedStart = $start;
        }

        $recognizedStart = $case['code'] === 'corrected_start' ? $standardStart : $calculatedStart;
        $reviewed = in_array($case['code'], ['corrected_start', 'missing_confirmation', 'reasonable_delay', 'early_approved'], true);
        $needsReview = in_array($case['code'], ['late_return', 'early_return', 'early_pending', 'not_clocked_out', 'offline_synced'], true);
        $sessionId = DevelopmentSeeder::record('work_sessions', ['driver_id' => $driver->id, 'service_date' => $date], [
            'timezone' => 'Asia/Jakarta', 'status' => $end === null ? 'open' : 'completed',
            'review_status' => $reviewed ? 'reviewed' : ($needsReview ? 'needs_review' : 'clear'),
            'created_by_user_id' => $driverAccount->id, 'attendance_policy_id' => $policyId,
            'standard_start_at' => $this->utc($standardStart), 'calculated_start_at' => $this->utc($calculatedStart),
            'calculated_end_at' => $end === null ? null : $this->utc($end),
            'calculated_duration_minutes' => $end === null ? null : (int) $calculatedStart->diffInMinutes($end),
            'recognized_start_at' => $this->utc($recognizedStart), 'recognized_end_at' => $end === null ? null : $this->utc($end),
            'recognized_duration_minutes' => $end === null ? null : (int) $recognizedStart->diffInMinutes($end),
            'calculated_at' => $this->utc($end ?? $start), 'lock_version' => $end === null ? 1 : 6,
            'calculation_snapshot' => json_encode([
                'seed_scenario' => $case['code'], 'method' => 'manual_geofence', 'origin_location_id' => $originId,
                'return_late_tolerance_minutes' => $policy->return_late_tolerance_minutes,
            ], JSON_THROW_ON_ERROR),
        ]);
        $clockInId = $this->attendanceEvent($sessionId, (int) $driverAccount->id, 'clock_in', $origin, $start);
        $departureAt = $start->addMinutes(5);
        $serviceId = $this->service($sessionId, 'departure', $passenger, $driver, (int) $driverAccount->id, $departureAt);
        $this->serviceEvent($serviceId, (int) $driverAccount->id, 'drive_in', $origin, $departureAt);
        $pickup = $passenger->pickup_time === null ? $departureAt->addMinutes(15) : $this->at($date, substr($passenger->pickup_time, 0, 8));
        $boardedAt = $pickup->greaterThan($departureAt) ? $pickup : $departureAt->addMinutes(10);

        if ($case['code'] !== 'missing_confirmation') {
            $this->serviceEvent($serviceId, (int) $passenger->user_id, 'user_boarded', $origin, $boardedAt);
        }

        if ($end !== null) {
            $standard = DB::table('service_standards')->where('passenger_id', $returnPassenger->id)->first();
            $standardMinutes = $returnPassenger->default_origin_type === 'MESS' ? 0 : ($standard?->return_minutes === null ? null : (int) $standard->return_minutes);
            $actualMinutes = max(0, ($standardMinutes ?? 30) + ($case['deviation'] ?? 0));
            $deviationMinutes = $standardMinutes === null ? null : $actualMinutes - $standardMinutes;
            $droppedOffAt = $end->subMinutes($actualMinutes);
            $returnServiceId = $this->service($sessionId, 'return', $returnPassenger, $driver, (int) $driverAccount->id, $droppedOffAt->subMinutes(30));
            $this->serviceEvent($returnServiceId, (int) $driverAccount->id, 'drive_in', $origin, $droppedOffAt->subMinutes(30));
            $this->serviceEvent($returnServiceId, (int) $returnPassenger->user_id, 'user_dropped_off', $returnLocation, $droppedOffAt);
            $syncId = $case['code'] === 'offline_synced'
                ? $this->syncEvent($sessionId, (int) $driverAccount->id, $returnLocation, $end, 'accepted', 'clock_out')
                : null;
            $this->attendanceEvent($sessionId, (int) $driverAccount->id, 'clock_out', $returnLocation, $end, $syncId);
            $snapshot = json_decode(DB::table('work_sessions')->where('id', $sessionId)->value('calculation_snapshot'), true, flags: JSON_THROW_ON_ERROR);
            $snapshot += [
                'actual_return_location_id' => $returnId, 'service_standard_id' => $standard?->id,
                'standard_return_minutes' => $standardMinutes, 'actual_return_minutes' => $actualMinutes,
                'return_deviation_minutes' => $deviationMinutes,
            ];
            DB::table('work_sessions')->where('id', $sessionId)->update(['calculation_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR)]);

            if (isset($case['deviation']) && $standardMinutes !== null && $deviationMinutes > 0) {
                $accepted = $case['code'] === 'reasonable_delay';
                $this->flag($sessionId, 'return_duration_deviation', 'return', $end, [
                    'status' => $accepted ? 'accepted' : 'open', 'actual_minutes' => $actualMinutes,
                    'standard_minutes' => $standardMinutes, 'deviation_minutes' => $deviationMinutes,
                    'tolerance_minutes' => $policy->return_late_tolerance_minutes,
                    'reviewed_by_user_id' => $accepted ? $staffId : null,
                    'reviewed_at' => $accepted ? $this->utc($end->addHour()) : null,
                    'review_notes' => $accepted ? 'Antrean parkir.' : null,
                ]);
            }
        }

        if (in_array($case['code'], ['early_pending', 'early_approved'], true)) {
            DevelopmentSeeder::record('early_attendance_requests', ['work_session_id' => $sessionId], [
                'attendance_event_id' => $clockInId, 'requested_by_user_id' => $driverAccount->id,
                'requested_start_at' => $this->utc($start), 'requested_at' => $this->utc($start),
                'driver_note' => 'Penjemputan lebih awal.',
                'status' => $earlyApproved ? 'approved' : 'pending',
                'reviewed_by_user_id' => $earlyApproved ? $staffId : null,
                'reviewed_at' => $earlyApproved ? $this->utc($start->addHour()) : null,
                'approved_start_at' => $earlyApproved ? $this->utc($start) : null,
            ]);
        }

        if ($case['code'] === 'corrected_start') {
            DevelopmentSeeder::record('attendance_revisions', ['work_session_id' => $sessionId, 'revision_number' => 1], [
                'revised_by_user_id' => $staffId, 'before_start_at' => $this->utc($calculatedStart),
                'before_end_at' => $this->utc($end), 'before_duration_minutes' => (int) $calculatedStart->diffInMinutes($end),
                'after_start_at' => $this->utc($recognizedStart), 'after_end_at' => $this->utc($end),
                'after_duration_minutes' => (int) $recognizedStart->diffInMinutes($end), 'notes' => null,
                'revised_at' => $this->utc($end->addHour()),
            ], timestamps: false);
        }

        if (in_array($case['code'], ['missing_confirmation', 'not_clocked_out', 'offline_synced'], true)) {
            $code = match ($case['code']) {
                'missing_confirmation' => 'missing_user_boarding',
                'not_clocked_out' => 'missing_clock_out',
                default => 'offline_sync_conflict',
            };
            $this->flag($sessionId, $code, 'general', $end ?? $start, [
                'status' => $case['code'] === 'missing_confirmation' ? 'accepted' : 'open',
                'reviewed_by_user_id' => $case['code'] === 'missing_confirmation' ? $staffId : null,
                'reviewed_at' => $case['code'] === 'missing_confirmation' ? $this->utc($end->addHour()) : null,
            ]);
        }

        if ($case['code'] === 'offline_synced') {
            $this->syncEvent($sessionId, (int) $returnPassenger->user_id, $returnLocation, $end, 'pending', 'user_boarded');
            $this->syncEvent($sessionId, (int) $driverAccount->id, $returnLocation, $end, 'rejected', 'clock_in');
            $this->syncEvent($sessionId, (int) $driverAccount->id, $returnLocation, $end, 'conflict', 'clock_out');
        }

        if (in_array($case['code'], ['late_return', 'corrected_start', 'reasonable_delay', 'missing_confirmation'], true)) {
            DevelopmentSeeder::record('attendance_notes', ['work_session_id' => $sessionId, 'author_user_id' => $driverAccount->id, 'phase' => in_array($case['code'], ['corrected_start', 'missing_confirmation'], true) ? 'departure' : 'return'], [
                'body' => $case['code'] === 'reasonable_delay' ? 'Menunggu antrean parkir.' : 'Menunggu User, mohon diperiksa.',
                'created_at' => $this->utc($end ?? $start),
            ], timestamps: false);
        }

        if ($reviewed) {
            $reviewedAt = $earlyApproved ? $start->addHour() : ($end ?? $start)->addHour();
            $action = match ($case['code']) {
                'corrected_start' => 'corrected',
                'missing_confirmation' => 'confirmation_exception_approved',
                'early_approved' => 'early_attendance_approved',
                default => 'accepted_as_reasonable',
            };
            $comparisonSnapshot = null;
            if ($case['code'] === 'reasonable_delay') {
                $service = DB::table('work_session_services')->where('id', $returnServiceId)->first();
                $comparisonSnapshot = app(ReturnAttendanceComparison::class)->evaluate(
                    DB::table('work_sessions')->where('id', $sessionId)->first(), $service,
                    DB::table('service_events')->where('work_session_service_id', $returnServiceId)->where('event_type', 'user_dropped_off')->first(),
                    DB::table('attendance_events')->where('work_session_id', $sessionId)->where('event_type', 'clock_out')->first(),
                    app(ReturnAttendancePolicy::class)->values($policy),
                );
            }
            DevelopmentSeeder::record('attendance_reviews', ['work_session_id' => $sessionId, 'action' => $action], [
                'reviewed_by_user_id' => $staffId, 'previous_status' => 'needs_review', 'new_status' => 'reviewed',
                'notes' => null, 'reviewed_at' => $this->utc($reviewedAt),
                'comparison_snapshot' => $comparisonSnapshot === null ? null : json_encode($comparisonSnapshot, JSON_THROW_ON_ERROR),
            ], timestamps: false);
            DevelopmentSeeder::record('audit_logs', ['subject_type' => WorkSession::class, 'subject_id' => $sessionId, 'action' => 'attendance.'.$action], [
                'actor_user_id' => $staffId, 'actor_role' => 'ga',
                'before_values' => json_encode(['recognized_start_at' => $this->utc($earlyApproved ? $standardStart : $calculatedStart)], JSON_THROW_ON_ERROR),
                'after_values' => json_encode(['recognized_start_at' => $this->utc($recognizedStart), 'review_status' => 'reviewed'], JSON_THROW_ON_ERROR),
                'occurred_at' => $this->utc($reviewedAt),
            ], timestamps: false);
        }
    }

    private function attendanceEvent(int $sessionId, int $actorId, string $type, object $location, CarbonImmutable $time, ?int $syncId = null): int
    {
        return DevelopmentSeeder::record('attendance_events', ['work_session_id' => $sessionId, 'event_type' => $type], [
            'recorded_by_user_id' => $actorId, 'location_id' => $location->id,
            'idempotency_key' => $syncId === null ? (string) Str::uuid() : DB::table('sync_events')->where('id', $syncId)->value('client_event_id'),
            'recorded_at' => $this->utc($time), 'received_at' => $this->utc($syncId === null ? $time : $time->addHour()),
            ...$this->gps($location, $time), 'distance_meters' => 0, 'radius_meters_snapshot' => $location->radius_meters,
            'location_snapshot' => json_encode([
                'code' => $location->code, 'name' => $location->name, 'type' => $location->type,
                'latitude' => $location->latitude, 'longitude' => $location->longitude,
                'radius_meters' => $location->radius_meters, 'clock_in_time' => $location->clock_in_time,
            ], JSON_THROW_ON_ERROR),
            'recorded_offline' => $syncId !== null, 'sync_event_id' => $syncId, 'created_at' => $this->utc($time),
        ], timestamps: false);
    }

    private function service(int $sessionId, string $phase, object $passenger, object $driver, int $actorId, CarbonImmutable $time): int
    {
        $account = DB::table('users')->where('id', $passenger->user_id)->firstOrFail();
        $vehicle = DB::table('vehicles')->where('id', $driver->default_vehicle_id)->firstOrFail();

        return DevelopmentSeeder::record('work_session_services', ['work_session_id' => $sessionId, 'phase' => $phase], [
            'passenger_id' => $passenger->id, 'vehicle_id' => $vehicle->id, 'origin_type' => $passenger->default_origin_type,
            'selected_by_user_id' => $actorId, 'selected_at' => $this->utc($time),
            'selection_snapshot' => json_encode([
                'user_nik' => $account->nik, 'user_name' => $account->name, 'plate_number' => $vehicle->plate_number,
                'origin_type' => $passenger->default_origin_type, 'mess_location_id' => $passenger->mess_location_id,
                'return_minutes' => $passenger->default_origin_type === 'AST' ? DB::table('service_standards')->where('passenger_id', $passenger->id)->value('return_minutes') : null,
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    private function serviceEvent(int $serviceId, int $actorId, string $type, object $location, CarbonImmutable $time): void
    {
        DevelopmentSeeder::record('service_events', ['work_session_service_id' => $serviceId, 'event_type' => $type], [
            'recorded_by_user_id' => $actorId, 'idempotency_key' => (string) Str::uuid(),
            'recorded_at' => $this->utc($time), 'received_at' => $this->utc($time), ...$this->gps($location, $time),
            'created_at' => $this->utc($time),
        ], timestamps: false);
    }

    /** @return array{latitude: string|float, longitude: string|float, accuracy_meters: int, location_captured_at: string} */
    private function gps(object $location, CarbonImmutable $time): array
    {
        return [
            'latitude' => $location->latitude, 'longitude' => $location->longitude,
            'accuracy_meters' => 5, 'location_captured_at' => $this->utc($time),
        ];
    }

    private function syncEvent(int $sessionId, int $actorId, object $location, CarbonImmutable $time, string $status, string $type): int
    {
        $payload = json_encode([
            'event_type' => $type, 'recorded_at' => $time->toIso8601String(), 'seed_scenario' => 'offline',
            'location_id' => $location->id, ...$this->gps($location, $time),
            'latitude' => $status === 'rejected' ? (float) $location->latitude + 1 : $location->latitude,
        ], JSON_THROW_ON_ERROR);

        return DevelopmentSeeder::record('sync_events', ['client_event_id' => (string) Str::uuid()], [
            'actor_user_id' => $actorId, 'device_id' => (string) Str::uuid(), 'client_session_id' => (string) Str::uuid(),
            'work_session_id' => $sessionId, 'event_type' => $type, 'base_version' => 1, 'recorded_offline' => true,
            'depends_on_event_id' => $status === 'pending' ? (string) Str::uuid() : null,
            'client_recorded_at' => $this->utc($time), 'received_at' => $this->utc($time->addHour()),
            'processed_at' => $status === 'pending' ? null : $this->utc($time->addHour()),
            'status' => $status, 'payload' => $payload, 'payload_hash' => hash('sha256', $payload),
            'rejection_code' => match ($status) {
                'rejected' => 'outside_geofence',
                'conflict' => 'stale_session_version',
                default => null,
            },
        ]);
    }

    /** @param array<string, mixed> $values */
    private function flag(int $sessionId, string $code, string $phase, CarbonImmutable $time, array $values): void
    {
        DevelopmentSeeder::record('attendance_flags', ['work_session_id' => $sessionId, 'code' => $code, 'phase' => $phase], [
            'severity' => 'warning', 'detected_at' => $this->utc($time), ...$values,
        ]);
    }

    private function at(string $date, string $time, string $timezone = 'Asia/Jakarta'): CarbonImmutable
    {
        return CarbonImmutable::parse($date.' '.$time, $timezone);
    }

    private function utc(CarbonImmutable $time): string
    {
        return $time->utc()->format('Y-m-d H:i:s.u');
    }
}
