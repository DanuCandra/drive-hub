<?php

namespace Database\Seeders;

use App\Models\WorkSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

class AttendanceScenarioSeeder extends Seeder
{
    private const array CASES = [
        'ast-cross-site' => ['driver' => 'DRV001', 'days' => 2, 'start' => '07:12', 'from' => 'AST1',
            'drive_in' => '16:40', 'end' => '17:27', 'to' => 'AST2'],
        'mess-other-site' => ['driver' => 'DRV003', 'days' => 2, 'start' => '06:35', 'from' => 'MESS-HARADA',
            'drive_in' => '17:40', 'user' => 'USR005', 'end' => '18:15', 'to' => 'MESS-KHOO'],
        'mess-reassignment' => ['driver' => 'DRV005', 'days' => 2, 'start' => '08:00', 'from' => 'AST2',
            'drive_in' => '18:00', 'previous_user' => 'USR008', 'user' => 'USR009', 'end' => '18:32', 'to' => 'MESS-KHOO'],
        'overnight' => ['driver' => 'DRV010', 'days' => 4, 'start' => '15:00', 'from' => 'MESS-ITO',
            'drive_in' => '23:40', 'user' => 'USR015', 'end' => '00:30', 'to' => 'MESS-ITO'],
        'corrected' => ['driver' => 'DRV006', 'days' => 3, 'start' => '08:16', 'from' => 'AST1',
            'drive_in' => '17:39', 'end' => '18:10', 'corrected_start' => '08:05',
            'reason' => 'Jam masuk dan jam pulang ditetapkan setelah GA memeriksa catatan pos.'],
        'waiting-security' => ['driver' => 'DRV002', 'days' => 1, 'start' => '09:10', 'from' => 'AST2', 'drive_in' => '17:45'],
        'waiting-user' => ['driver' => 'DRV012', 'days' => 1, 'start' => '07:42', 'from' => 'MESS-OMURA',
            'drive_in' => '18:17', 'user' => 'USR019'],
        'working' => ['driver' => 'DRV004', 'days' => 1, 'start' => '08:22', 'from' => 'AST1'],
    ];

    public function run(): void
    {
        DevelopmentSeeder::ensureAllowed();
        $today = CarbonImmutable::now('Asia/Jakarta')->startOfDay();
        $locations = DB::table('locations')->get()->keyBy('code');

        DB::transaction(function () use ($today, $locations): void {
            foreach (self::CASES as $code => $case) {
                $this->createCase($code, $case, $today->subDays($case['days']), $locations->get($case['from']), $locations->get($case['to'] ?? ''));
            }
        }, 3);
    }

    /**
     * @param  array{driver: string, days: int, start: string, from: string, drive_in?: string, end?: string, to?: string, user?: string, previous_user?: string, corrected_start?: string, reason?: string}  $case
     */
    private function createCase(string $code, array $case, CarbonImmutable $date, object $startLocation, ?object $endLocation): void
    {
        $key = $this->eventKey($code, 'clock_in');
        if (DB::table('attendance_events')->where('idempotency_key', $key)->exists()) {
            return;
        }

        $driver = DB::table('drivers as d')->join('users as u', 'u.id', '=', 'd.user_id')
            ->where('u.nik', $case['driver'])->sole(['d.id', 'd.user_id', 'd.default_vehicle_id', 'u.name']);
        $dateLabel = $date->toDateString();
        $sessions = DB::table('work_sessions')->where('driver_id', $driver->id);
        if ($sessions->where(fn (Builder $scope): Builder => $scope->where('service_date', $dateLabel)->orWhereNull('recognized_end_at'))->exists()) {
            return;
        }

        $actualStart = $date->setTimeFromTimeString($case['start']);
        $start = $date->setTimeFromTimeString($case['corrected_start'] ?? $case['start']);
        $driveIn = isset($case['drive_in']) ? $date->setTimeFromTimeString($case['drive_in']) : null;
        $end = isset($case['end']) ? $date->setTimeFromTimeString($case['end']) : null;
        if ($end?->lt($actualStart)) {
            $end = $end->addDay();
        }
        $revisedAt = isset($case['reason']) ? $end->addMinutes(15) : null;

        $sessionId = (int) DB::table('work_sessions')->insertGetId([
            'driver_id' => $driver->id, 'service_date' => $dateLabel,
            'recognized_start_at' => $this->utc($start),
            'recognized_end_at' => $end === null ? null : $this->utc($end),
            'recognized_duration_minutes' => $end === null ? null : (int) $start->diffInMinutes($end),
            'lock_version' => 1 + (int) ($driveIn !== null) + (int) isset($case['previous_user']) + (int) ($end !== null),
            'created_at' => $this->utc($actualStart), 'updated_at' => $this->utc($revisedAt ?? $end ?? $driveIn ?? $actualStart),
        ]);

        $this->recordEvent($sessionId, 'clock_in', $key, (int) $driver->user_id, 'driver', $startLocation, $actualStart);
        if ($driveIn === null) {
            return;
        }

        $vehicle = DB::table('vehicles')->where('id', $driver->default_vehicle_id)->sole();
        if (isset($case['previous_user'])) {
            $this->assignReturn($sessionId, $code, $driver, $vehicle, $this->passenger($case['previous_user']), $driveIn->subMinutes(8), $driveIn);
        }
        $recipient = isset($case['user']) ? $this->passenger($case['user']) : null;
        $assignment = $this->assignReturn($sessionId, $code, $driver, $vehicle, $recipient, $driveIn);

        if ($revisedAt !== null) {
            $this->recordCorrection($sessionId, $case['reason'], $actualStart, $start, $end, $revisedAt);
        } elseif ($endLocation !== null && $end !== null) {
            $actor = $recipient === null ? DevelopmentSeeder::id('users', ['nik' => 'SEC001']) : (int) $recipient->user_id;
            $this->recordEvent($sessionId, 'clock_out', $this->eventKey($code, 'clock_out'), $actor,
                $recipient === null ? 'security' : 'user', $endLocation, $end, $assignment);
        }
    }

    private function passenger(string $nik): object
    {
        return DB::table('passengers as p')->join('users as u', 'u.id', '=', 'p.user_id')
            ->where('u.nik', $nik)->sole(['p.id', 'p.user_id', 'u.nik', 'u.name']);
    }

    private function assignReturn(int $session, string $code, object $driver, object $vehicle, ?object $recipient,
        CarbonImmutable $selected, ?CarbonImmutable $superseded = null): int
    {
        return (int) DB::table('return_assignments')->insertGetId([
            'work_session_id' => $session, 'destination_type' => $recipient === null ? 'AST' : 'MESS',
            'passenger_id' => $recipient?->id, 'vehicle_id' => $vehicle->id, 'selected_by_user_id' => $driver->user_id,
            'idempotency_key' => $this->eventKey($code, $superseded === null ? 'drive_in' : 'previous_drive_in'),
            'selected_at' => $this->utc($selected), 'superseded_at' => $superseded === null ? null : $this->utc($superseded),
            'selection_snapshot' => json_encode([
                'driver_name' => $driver->name, 'user_name' => $recipient?->name, 'user_nik' => $recipient?->nik,
                'plate_number' => $vehicle->plate_number, 'brand' => $vehicle->brand, 'model' => $vehicle->model,
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    private function recordEvent(int $session, string $type, string $key, int $actor, string $role, object $location,
        CarbonImmutable $at, ?int $assignment = null): void
    {
        $gps = $role !== 'security';
        $time = $this->utc($at);
        DB::table('attendance_events')->insert([
            'work_session_id' => $session, 'return_assignment_id' => $assignment,
            'recorded_by_user_id' => $actor, 'actor_role' => $role, 'event_type' => $type,
            'location_source' => $gps ? 'gps' : 'master',
            'location_id' => $location->id, 'location_name' => $location->name, 'location_type' => $location->type,
            'latitude' => $location->latitude, 'longitude' => $location->longitude,
            'accuracy_meters' => $gps ? 8 : null, 'distance_meters' => $gps ? 0 : null,
            'radius_meters_snapshot' => $gps ? $location->radius_meters : null,
            'location_captured_at' => $gps ? $time : null,
            'recorded_at' => $time, 'received_at' => $time, 'idempotency_key' => $key, 'created_at' => $time,
        ]);
    }

    private function recordCorrection(int $session, string $reason, CarbonImmutable $originalStart,
        CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $revisedAt): void
    {
        $actor = DevelopmentSeeder::id('users', ['nik' => 'GA001']);
        $revisedTime = $this->utc($revisedAt);
        DB::table('attendance_revisions')->insert([
            'work_session_id' => $session, 'revised_by_user_id' => $actor, 'revision_number' => 1,
            'before_start_at' => $this->utc($originalStart), 'before_end_at' => null,
            'after_start_at' => $this->utc($start), 'after_end_at' => $this->utc($end),
            'reason' => $reason, 'revised_at' => $revisedTime,
        ]);
        DB::table('audit_logs')->insert([
            'actor_user_id' => $actor, 'actor_role' => 'ga', 'action' => 'attendance.corrected',
            'subject_type' => WorkSession::class, 'subject_id' => $session, 'occurred_at' => $revisedTime,
            'before_values' => json_encode(['start_at' => $this->utc($originalStart), 'end_at' => null], JSON_THROW_ON_ERROR),
            'after_values' => json_encode(['start_at' => $this->utc($start), 'end_at' => $this->utc($end), 'reason' => $reason], JSON_THROW_ON_ERROR),
        ]);
    }

    private function eventKey(string $code, string $action): string
    {
        return Uuid::uuid5(Uuid::NAMESPACE_URL, "ast-drivehub:attendance-scenario:$code:$action")->toString();
    }

    private function utc(CarbonImmutable $time): string
    {
        return $time->utc()->format('Y-m-d H:i:s.u');
    }
}
