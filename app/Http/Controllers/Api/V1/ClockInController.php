<?php

namespace App\Http\Controllers\Api\V1;

use App\Geofence;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ClockInRequest;
use App\Http\Requests\Api\V1\EarlyClockInRequest;
use App\Http\Resources\Api\V1\ClockInResource;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Location;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClockInController extends Controller
{
    public function __invoke(ClockInRequest $request, Geofence $geofence): JsonResponse
    {
        return $this->record($request, $geofence, false);
    }

    public function early(EarlyClockInRequest $request, Geofence $geofence): JsonResponse
    {
        return $this->record($request, $geofence, true);
    }

    private function record(ClockInRequest $request, Geofence $geofence, bool $early): JsonResponse
    {
        $receivedAt = CarbonImmutable::now('UTC');
        $fix = $request->validated();
        $capturedAt = CarbonImmutable::parse($fix['captured_at'], 'UTC');
        try {
            $result = DB::transaction(function () use ($request, $geofence, $receivedAt, $fix, $capturedAt, $early): array {
                $actor = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                abort_unless($actor->is_active && $actor->role === 'driver', 403);
                $driver = Driver::query()->where('user_id', $actor->id)->lockForUpdate()->first();
                abort_unless($driver, 422, 'Profil Driver belum diatur.');
                $previous = DB::table('attendance_events')->where('idempotency_key', $fix['idempotency_key'])->first();
                if ($previous) {
                    $submission = DB::table('early_attendance_requests')->where('attendance_event_id', $previous->id)->first();
                    abort_unless(($submission !== null) === $early && (! $early || $submission->driver_note === ($fix['driver_note'] ?? null)), 409, 'Permintaan absensi berbeda. Perbarui halaman.');
                    abort_unless(
                        (int) $previous->recorded_by_user_id === $actor->id && $previous->event_type === 'clock_in'
                        && number_format((float) $previous->latitude, 7, '.', '') === number_format((float) $fix['latitude'], 7, '.', '')
                        && number_format((float) $previous->longitude, 7, '.', '') === number_format((float) $fix['longitude'], 7, '.', '')
                        && number_format((float) $previous->accuracy_meters, 2, '.', '') === number_format((float) $fix['accuracy_meters'], 2, '.', '')
                        && CarbonImmutable::parse($previous->location_captured_at, 'UTC')->equalTo($capturedAt),
                        409, 'Permintaan absensi berbeda. Perbarui halaman untuk melihat statusnya.'
                    );
                    $session = DB::table('work_sessions')->where('id', $previous->work_session_id)->where('driver_id', $driver->id)->first();
                    abort_unless($session, 409, 'Permintaan absensi berbeda.');

                    return $this->projection($previous, $session, true);
                }
                $locations = Location::orderBy('id')->sharedLock()->get();
                $recordedAt = CarbonImmutable::now('UTC');
                $age = $capturedAt->diffInSeconds($recordedAt, false);
                if ($age > config('gps.max_fix_age_seconds') || $age < -config('gps.future_tolerance_seconds')) {
                    throw ValidationException::withMessages(['captured_at' => 'Posisi GPS sudah tidak mutakhir. Periksa waktu HP lalu ambil lokasi kembali.']);
                }
                $position = $geofence->check((float) $fix['latitude'], (float) $fix['longitude'], (float) $fix['accuracy_meters'], $locations);
                if ($position['status'] !== 'inside') {
                    throw ValidationException::withMessages(['location' => match ($position['status']) {
                        'outside' => 'Anda berada di luar radius absensi.',
                        'uncertain' => 'GPS belum akurat. Ambil lokasi kembali.',
                        default => 'Lokasi absensi belum diatur. Hubungi GA.',
                    }]);
                }
                $location = $locations->firstWhere('id', $position['location']['id']);
                $date = $recordedAt->setTimezone($location->timezone)->toDateString();
                $sessions = DB::table('work_sessions')->where('driver_id', $driver->id);
                abort_if((clone $sessions)->where('status', 'open')->exists(), 409, 'Anda sudah memiliki sesi absensi yang belum ditutup.');
                abort_if((clone $sessions)->where('service_date', $date)->exists(), 409, 'Absensi hari ini sudah tercatat.');
                ['standard' => $standard, 'opens' => $opens] = $location->clockInSchedule($recordedAt);
                $beforeOpening = $recordedAt->lessThan($opens);
                if ($early && ! $beforeOpening) {
                    throw ValidationException::withMessages(['early_clock_in' => 'Absen Masuk sudah dibuka. Gunakan Absen Masuk.']);
                }
                if (! $early && $beforeOpening) {
                    $time = $opens->setTimezone($location->timezone)->format('H.i');
                    throw ValidationException::withMessages(['clock_in' => "Absen Masuk dibuka pukul {$time}."]);
                }

                $effective = $recordedAt->greaterThan($standard) ? $recordedAt : $standard;
                $snapshot = $location->only(['id', 'code', 'name', 'type', 'latitude', 'longitude', 'radius_meters', 'clock_in_time', 'clock_in_window_minutes', 'timezone']);
                $sessionId = DB::table('work_sessions')->insertGetId([
                    'driver_id' => $driver->id, 'service_date' => $date, 'timezone' => $location->timezone,
                    'status' => 'open', 'review_status' => 'clear', 'created_by_user_id' => $actor->id,
                    'standard_start_at' => $this->storedTime($standard),
                    'calculated_start_at' => $this->storedTime($effective),
                    'recognized_start_at' => $this->storedTime($effective),
                    'calculated_at' => $this->storedTime($recordedAt),
                    'calculation_snapshot' => json_encode(['method' => 'manual_geofence', 'clock_in_location' => $snapshot, 'standard_start_at' => $standard->toISOString(), 'clock_in_opens_at' => $opens->toISOString()], JSON_THROW_ON_ERROR),
                    'lock_version' => 1, 'created_at' => $this->storedTime($recordedAt), 'updated_at' => $this->storedTime($recordedAt),
                ]);
                $eventId = DB::table('attendance_events')->insertGetId([
                    'work_session_id' => $sessionId, 'recorded_by_user_id' => $actor->id, 'event_type' => 'clock_in',
                    'location_id' => $location->id, 'idempotency_key' => $fix['idempotency_key'],
                    'recorded_at' => $this->storedTime($recordedAt), 'received_at' => $this->storedTime($receivedAt),
                    'latitude' => $fix['latitude'], 'longitude' => $fix['longitude'], 'accuracy_meters' => $fix['accuracy_meters'],
                    'location_captured_at' => $this->storedTime($capturedAt), 'distance_meters' => $position['location']['distance_meters'],
                    'radius_meters_snapshot' => $location->radius_meters, 'location_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                    'recorded_offline' => false, 'created_at' => $this->storedTime($recordedAt),
                ]);
                AuditLog::create([
                    'actor_user_id' => $actor->id, 'actor_role' => $actor->role, 'action' => 'attendance.clock_in',
                    'subject_type' => 'work_session', 'subject_id' => $sessionId,
                    'after_values' => ['attendance_event_id' => $eventId, 'recorded_at' => $recordedAt->toISOString(), 'recognized_start_at' => $effective->toISOString(), 'location_id' => $location->id],
                    'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'occurred_at' => $recordedAt,
                ]);

                if ($early) {
                    $submissionId = DB::table('early_attendance_requests')->insertGetId([
                        'work_session_id' => $sessionId, 'attendance_event_id' => $eventId, 'requested_by_user_id' => $actor->id,
                        'requested_start_at' => $this->storedTime($recordedAt), 'driver_note' => $fix['driver_note'] ?? null,
                        'status' => 'pending', 'requested_at' => $this->storedTime($recordedAt),
                        'created_at' => $this->storedTime($recordedAt), 'updated_at' => $this->storedTime($recordedAt),
                    ]);
                    AuditLog::create([
                        'actor_user_id' => $actor->id, 'actor_role' => $actor->role, 'action' => 'attendance.early_requested',
                        'subject_type' => 'early_attendance_request', 'subject_id' => $submissionId,
                        'after_values' => ['work_session_id' => $sessionId, 'requested_start_at' => $recordedAt->toISOString(), 'driver_note' => $fix['driver_note'] ?? null],
                        'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'occurred_at' => $recordedAt,
                    ]);
                }

                return $this->projection(DB::table('attendance_events')->find($eventId), DB::table('work_sessions')->find($sessionId), false);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Absensi sudah diproses. Perbarui halaman untuk melihat statusnya.');
        }

        return (new ClockInResource($result))->response()->setStatusCode($result['replayed'] ? 200 : 201)->header('Cache-Control', 'no-store, private');
    }

    private function storedTime(CarbonImmutable $time): string
    {
        return $time->format('Y-m-d H:i:s.u');
    }

    /** @return array<string, mixed> */
    private function projection(object $event, object $session, bool $replayed): array
    {
        $location = json_decode($event->location_snapshot, true, flags: JSON_THROW_ON_ERROR);

        return [
            'id' => (string) $event->id, 'work_session_id' => (string) $session->id, 'replayed' => $replayed,
            'recorded_at' => CarbonImmutable::parse($event->recorded_at, 'UTC')->toISOString(),
            'recognized_start_at' => CarbonImmutable::parse($session->recognized_start_at, 'UTC')->toISOString(),
            'early_status' => DB::table('early_attendance_requests')->where('work_session_id', $session->id)->value('status'),
            'location' => ['id' => (string) $event->location_id, 'name' => $location['name'], 'type' => $location['type']],
        ];
    }
}
