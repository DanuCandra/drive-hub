<?php

namespace App\Http\Controllers\Api\V1;

use App\AuditRecorder;
use App\Geofence;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ClockInRequest;
use App\Models\Location;
use App\Models\User;
use App\Models\WorkSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClockInController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $driver = $request->user()->driver;
        $session = $driver?->workSessions()->whereNull('recognized_end_at')->first();
        $completed = $session ? null : $driver?->workSessions()->whereNotNull('recognized_end_at')
            ->orderByDesc('recognized_end_at')->orderByDesc('id')->first();

        return $this->response([
            'profile_configured' => $driver !== null,
            'session' => $session ? $this->session($session) + [
                'elapsed_seconds' => max(0, (int) $session->recognized_start_at->diffInSeconds(CarbonImmutable::now('UTC'))),
                'return_started' => DB::table('return_assignments')->where('work_session_id', $session->id)->whereNull('superseded_at')->exists(),
            ] : null,
            'completed_session' => $completed ? [
                'id' => (string) $completed->id,
                'service_date' => $completed->service_date->toDateString(),
                'clock_in_at' => $completed->recognized_start_at->toISOString(),
                'clock_out_at' => $completed->recognized_end_at->toISOString(),
                'duration_minutes' => $completed->recognized_duration_minutes,
            ] : null,
        ]);
    }

    public function checkLocation(ClockInRequest $request, Geofence $geofence): JsonResponse
    {
        abort_unless($request->user()->driver()->exists(), 422, 'Profil Driver belum diatur.');
        $fix = $request->gpsFix();
        $checkedAt = CarbonImmutable::now('UTC');
        $validFor = $fix->validFor($checkedAt);
        $result = $geofence->check($fix->latitude, $fix->longitude, $fix->accuracy, Location::all());

        return $this->response([
            'status' => $result['status'],
            'location_name' => $result['status'] === 'inside' ? $result['location']['name'] : null,
            'nearest_location_name' => $result['status'] === 'outside' ? $result['location']['name'] : null,
            'valid_for_seconds' => $validFor,
        ]);
    }

    public function store(ClockInRequest $request, Geofence $geofence): JsonResponse
    {
        $fix = $request->gpsFix();
        $receivedAt = CarbonImmutable::now('UTC');
        $key = strtolower($request->validated('idempotency_key'));
        try {
            $outcome = DB::transaction(function () use ($request, $geofence, $fix, $receivedAt, $key): array {
                $actor = User::lockForUpdate()->findOrFail($request->user()->id);
                abort_unless($actor->role === 'driver' && $actor->is_active, 403, 'Akses tidak diizinkan.');

                $previous = DB::table('attendance_events')->where('idempotency_key', $key)->first();
                if ($previous) {
                    abort_unless(
                        (int) $previous->recorded_by_user_id === $actor->id
                        && $previous->event_type === 'clock_in'
                        && $fix->matches($previous),
                        409, 'Permintaan Clock In berbeda. Periksa status absensi kembali.',
                    );

                    return ['rejected' => false, 'session' => WorkSession::findOrFail($previous->work_session_id), 'replayed' => true];
                }

                $driver = $actor->driver()->lockForUpdate()->first();
                abort_unless($driver, 422, 'Profil Driver belum diatur.');
                abort_if($driver->workSessions()->whereNull('recognized_end_at')->exists(), 409, 'Sesi sebelumnya masih aktif.');

                $fix->validFor($receivedAt);
                $result = $geofence->check($fix->latitude, $fix->longitude, $fix->accuracy, Location::sharedLock()->get());
                if ($result['status'] !== 'inside') {
                    $message = match ($result['status']) {
                        'outside' => 'Di luar radius lokasi absensi.',
                        'uncertain' => 'Lokasi belum akurat. Coba lagi di tempat terbuka.',
                        'ambiguous' => 'Ada lokasi absensi dengan pin yang sama. Hubungi admin.',
                        default => 'Lokasi absensi belum diatur.',
                    };

                    return [
                        'rejected' => true,
                        'actor' => $actor,
                        'result' => $result,
                        'message' => $message,
                    ];
                }

                $timestamp = $receivedAt->format('Y-m-d H:i:s.u');
                $serviceDate = $receivedAt->setTimezone('Asia/Jakarta')->toDateString();
                $session = $driver->workSessions()->create([
                    'service_date' => $serviceDate,
                    'recognized_start_at' => $receivedAt,
                ]);
                $evidence = $fix->evidence($result['location']);
                DB::table('attendance_events')->insert([
                    'work_session_id' => $session->id,
                    'recorded_by_user_id' => $actor->id,
                    'actor_role' => 'driver',
                    'event_type' => 'clock_in',
                    'recorded_at' => $timestamp,
                    'received_at' => $timestamp,
                    'idempotency_key' => $key,
                    'created_at' => $timestamp,
                ] + $evidence);

                AuditRecorder::record(
                    action: 'attendance.clock_in',
                    request: $request,
                    actor: $actor,
                    actorRole: 'driver',
                    subjectType: WorkSession::class,
                    subjectId: $session->id,
                    afterValues: [
                        'driver_name' => $actor->name,
                        'driver_nik' => $actor->nik,
                        'service_date' => $serviceDate,
                        'location_name' => $evidence['location_name'],
                        'location_type' => $evidence['location_type'],
                        'distance_meters' => round((float) $evidence['distance_meters'], 1),
                        'accuracy_meters' => round((float) $evidence['accuracy_meters'], 1),
                    ],
                    occurredAt: $receivedAt,
                );

                return ['rejected' => false, 'session' => $session, 'replayed' => false];
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Status Clock In sudah berubah. Periksa kembali.');
        }

        if ($outcome['rejected']) {
            $result = $outcome['result'];
            $nearest = $result['location'] ?? null;

            AuditRecorder::record(
                action: 'attendance.clock_in_rejected',
                request: $request,
                actor: $outcome['actor'],
                actorRole: 'driver',
                afterValues: [
                    'driver_name' => $outcome['actor']->name,
                    'driver_nik' => $outcome['actor']->nik,
                    'rejection_reason' => $outcome['message'],
                    'nearest_location_name' => is_array($nearest) ? ($nearest['name'] ?? null) : null,
                    'distance_meters' => is_array($nearest) && isset($nearest['distance_meters'])
                        ? round((float) $nearest['distance_meters'], 1)
                        : null,
                    'accuracy_meters' => round($fix->accuracy, 1),
                ],
                occurredAt: $receivedAt,
            );

            return response()->json([
                'message' => $outcome['message'],
                'errors' => ['location' => [$outcome['message']]],
                'data' => ['nearest_location_name' => $result['status'] === 'outside' ? $result['location']['name'] : null],
            ], 422)->header('Cache-Control', 'no-store, private');
        }

        return $this->response($this->session($outcome['session']), $outcome['replayed'] ? 200 : 201);
    }

    /** @return array{id: string, clock_in_at: string, location_name: ?string, active: bool} */
    private function session(WorkSession $session): array
    {
        $event = DB::table('attendance_events')->where('work_session_id', $session->id)->where('event_type', 'clock_in')->first(['location_name', 'recorded_at']);
        $timestamp = $event ? CarbonImmutable::parse($event->recorded_at, 'UTC') : $session->recognized_start_at;

        return [
            'id' => (string) $session->id,
            'clock_in_at' => $timestamp->toISOString(),
            'location_name' => $event?->location_name,
            'active' => $session->recognized_end_at === null,
        ];
    }

    private function response(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status)->header('Cache-Control', 'no-store, private');
    }
}
