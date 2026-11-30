<?php

namespace App\Http\Controllers\Api\V1;

use App\ClockOutGate;
use App\Geofence;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ClockOutRequest;
use App\Http\Resources\Api\V1\ClockOutResource;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Location;
use App\Models\User;
use App\ReturnAttendanceComparison;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClockOutController extends Controller
{
    public function __invoke(ClockOutRequest $request, string $session, ClockOutGate $gate, Geofence $geofence, ReturnAttendanceComparison $comparison): JsonResponse
    {
        $fix = $request->validated();
        $receivedAt = CarbonImmutable::now('UTC');
        $capturedAt = CarbonImmutable::parse($fix['captured_at'], 'UTC');
        try {
            $result = DB::transaction(function () use ($request, $session, $gate, $geofence, $fix, $receivedAt, $capturedAt, $comparison): array {
                $actor = User::lockForUpdate()->findOrFail($request->user()->id);
                abort_unless($actor->is_active && $actor->role === 'driver', 403);
                $driver = Driver::where('user_id', $actor->id)->lockForUpdate()->first();
                abort_unless($driver, 404, 'Sesi absensi tidak ditemukan.');
                $work = DB::table('work_sessions')->where('id', $session)->where('driver_id', $driver->id)->lockForUpdate()->first();
                abort_unless($work, 404, 'Sesi absensi tidak ditemukan.');
                $previous = DB::table('attendance_events')->where('idempotency_key', $fix['idempotency_key'])->first();
                if ($previous) {
                    abort_unless((int) $previous->work_session_id === (int) $work->id && (int) $previous->recorded_by_user_id === $actor->id && $previous->event_type === 'clock_out'
                        && number_format((float) $previous->latitude, 7, '.', '') === number_format((float) $fix['latitude'], 7, '.', '')
                        && number_format((float) $previous->longitude, 7, '.', '') === number_format((float) $fix['longitude'], 7, '.', '')
                        && number_format((float) $previous->accuracy_meters, 2, '.', '') === number_format((float) $fix['accuracy_meters'], 2, '.', '')
                        && CarbonImmutable::parse($previous->location_captured_at, 'UTC')->equalTo($capturedAt),
                        409, 'Permintaan absensi berbeda. Perbarui beranda.');

                    return $this->projection($previous, $work, true);
                }
                abort_unless($gate->canClose($work), 409, 'Selesaikan layanan Pulang dan konfirmasi User turun terlebih dahulu.');
                $locations = Location::orderBy('id')->sharedLock()->get();
                $recordedAt = CarbonImmutable::now('UTC');
                $age = $capturedAt->diffInSeconds($recordedAt, false);
                if ($age > config('gps.max_fix_age_seconds') || $age < -config('gps.future_tolerance_seconds')) {
                    throw ValidationException::withMessages(['captured_at' => 'Posisi GPS sudah tidak mutakhir. Ambil lokasi kembali.']);
                }
                $clockIn = DB::table('attendance_events')->where('work_session_id', $work->id)->where('event_type', 'clock_in')->first();
                $latestServiceTime = DB::table('service_events')->whereIn('work_session_service_id', DB::table('work_session_services')->select('id')->where('work_session_id', $work->id))->max('recorded_at');
                abort_if($recordedAt->lessThan(CarbonImmutable::parse($clockIn->recorded_at, 'UTC'))
                    || ($latestServiceTime !== null && $recordedAt->lessThan(CarbonImmutable::parse($latestServiceTime, 'UTC'))), 409, 'Urutan waktu absensi belum valid. Hubungi GA.');
                $position = $geofence->check((float) $fix['latitude'], (float) $fix['longitude'], (float) $fix['accuracy_meters'], $locations);
                if ($position['status'] !== 'inside') {
                    throw ValidationException::withMessages(['location' => match ($position['status']) {
                        'outside' => 'Anda berada di luar radius absensi. Datangi salah satu lokasi AST/MESS yang ditetapkan IT/GA.',
                        'uncertain' => 'GPS belum akurat. Ambil lokasi kembali.',
                        default => 'Lokasi absensi belum diatur. Hubungi IT/GA.',
                    }]);
                }
                $location = $position['status'] === 'inside' ? $locations->firstWhere('id', $position['location']['id']) : null;
                $snapshot = ['status' => $position['status'], 'location' => $location?->only(['id', 'code', 'name', 'type', 'latitude', 'longitude', 'radius_meters', 'timezone']), 'nearest_location' => $position['location']];
                $time = $recordedAt->format('Y-m-d H:i:s.u');
                $eventId = DB::table('attendance_events')->insertGetId([
                    'work_session_id' => $work->id, 'recorded_by_user_id' => $actor->id, 'event_type' => 'clock_out',
                    'idempotency_key' => $fix['idempotency_key'], 'recorded_at' => $time, 'received_at' => $receivedAt->format('Y-m-d H:i:s.u'),
                    'latitude' => $fix['latitude'], 'longitude' => $fix['longitude'], 'accuracy_meters' => $fix['accuracy_meters'],
                    'location_captured_at' => $capturedAt->format('Y-m-d H:i:s.u'), 'location_id' => $location?->id,
                    'distance_meters' => $location ? $position['location']['distance_meters'] : null, 'radius_meters_snapshot' => $location?->radius_meters,
                    'location_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'recorded_offline' => false, 'created_at' => $time,
                ]);
                $calculatedMinutes = $this->duration($work->calculated_start_at, $recordedAt);
                $recognizedMinutes = $this->duration($work->recognized_start_at, $recordedAt);
                $calculation = $work->calculation_snapshot === null ? [] : json_decode($work->calculation_snapshot, true, flags: JSON_THROW_ON_ERROR);
                $returnService = DB::table('work_session_services')->where('work_session_id', $work->id)->where('phase', 'return')->first();
                $dropoff = $returnService ? DB::table('service_events')->where('work_session_service_id', $returnService->id)->where('event_type', 'user_dropped_off')->first() : null;
                $calculation['return_comparison'] = $comparison->capture($returnService, $dropoff, DB::table('attendance_events')->find($eventId));
                $calculation['clock_out'] = ['event_id' => $eventId, 'actual_at' => $recordedAt->toISOString(), 'location' => $snapshot];
                DB::table('work_sessions')->where('id', $work->id)->update([
                    'status' => 'completed', 'calculated_end_at' => $time, 'recognized_end_at' => $time,
                    'calculated_duration_minutes' => $calculatedMinutes, 'recognized_duration_minutes' => $recognizedMinutes,
                    'calculated_at' => $time, 'calculation_snapshot' => json_encode($calculation, JSON_THROW_ON_ERROR),
                    'lock_version' => $work->lock_version + 1, 'updated_at' => $time,
                ]);
                AuditLog::create([
                    'actor_user_id' => $actor->id, 'actor_role' => $actor->role, 'action' => 'attendance.clock_out',
                    'subject_type' => 'App\\Models\\WorkSession', 'subject_id' => $work->id,
                    'before_values' => ['status' => $work->status, 'recognized_end_at' => $work->recognized_end_at, 'recognized_duration_minutes' => $work->recognized_duration_minutes],
                    'after_values' => ['attendance_event_id' => $eventId, 'clock_out_at' => $recordedAt->toISOString(), 'recognized_duration_minutes' => $recognizedMinutes, 'location_id' => $location?->id],
                    'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'occurred_at' => $recordedAt,
                ]);

                return $this->projection(DB::table('attendance_events')->find($eventId), DB::table('work_sessions')->find($work->id), false);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Absensi sudah diproses. Perbarui beranda.');
        }

        return (new ClockOutResource($result))->response()->setStatusCode($result['replayed'] ? 200 : 201)->header('Cache-Control', 'no-store, private');
    }

    private function duration(string $start, CarbonImmutable $end): int
    {
        return (int) floor(max(0, CarbonImmutable::parse($start, 'UTC')->diffInSeconds($end, false)) / 60);
    }

    /** @return array<string, mixed> */
    private function projection(object $event, object $session, bool $replayed): array
    {
        $snapshot = json_decode($event->location_snapshot, true, flags: JSON_THROW_ON_ERROR);

        return ['id' => (string) $event->id, 'work_session_id' => (string) $event->work_session_id,
            'clock_out_at' => CarbonImmutable::parse($event->recorded_at, 'UTC')->toISOString(),
            'end_at' => CarbonImmutable::parse($session->recognized_end_at, 'UTC')->toISOString(),
            'duration_minutes' => (int) $session->recognized_duration_minutes, 'location' => $snapshot['location'] ?? ($event->location_id === null ? null : $snapshot), 'location_status' => $snapshot['status'] ?? ($event->location_id === null ? 'outside' : 'inside'), 'replayed' => $replayed];
    }
}
