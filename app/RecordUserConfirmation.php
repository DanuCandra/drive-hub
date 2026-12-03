<?php

namespace App;

use App\Models\AuditLog;
use App\Models\Passenger;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordUserConfirmation
{
    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(int $actorId, string $service, array $input, string $phase, ?string $ipAddress, ?string $userAgent): array
    {
        $eventType = $phase === 'return' ? 'user_dropped_off' : 'user_boarded';
        $verb = $phase === 'return' ? 'turun' : 'naik';
        $receivedAt = CarbonImmutable::now('UTC');
        $capturedAt = CarbonImmutable::parse($input['captured_at'], 'UTC');
        try {
            $result = DB::transaction(function () use ($actorId, $service, $input, $receivedAt, $capturedAt, $phase, $eventType, $verb, $ipAddress, $userAgent): array {
                $actor = User::lockForUpdate()->findOrFail($actorId);
                abort_unless($actor->is_active && $actor->role === 'user', 403);
                $passenger = Passenger::where('user_id', $actor->id)->lockForUpdate()->first();
                abort_unless($passenger, 404, 'Layanan tidak ditemukan.');
                $selected = DB::table('work_session_services')->where('id', $service)->where('passenger_id', $passenger->id)->where('phase', $phase)->first();
                abort_unless($selected, 404, 'Layanan tidak ditemukan.');
                $session = DB::table('work_sessions')->where('id', $selected->work_session_id)->lockForUpdate()->first();
                abort_unless($session, 404, 'Layanan tidak ditemukan.');
                $selected = DB::table('work_session_services')->where('id', $service)->where('work_session_id', $session->id)->where('passenger_id', $passenger->id)->where('phase', $phase)->lockForUpdate()->first();
                abort_unless($selected, 404, 'Layanan tidak ditemukan.');
                $previous = DB::table('service_events')->where('idempotency_key', $input['idempotency_key'])->first();
                if ($previous) {
                    abort_unless((int) $previous->work_session_service_id === (int) $selected->id && (int) $previous->recorded_by_user_id === $actor->id && $previous->event_type === $eventType
                        && number_format((float) $previous->latitude, 7, '.', '') === number_format((float) $input['latitude'], 7, '.', '')
                        && number_format((float) $previous->longitude, 7, '.', '') === number_format((float) $input['longitude'], 7, '.', '')
                        && number_format((float) $previous->accuracy_meters, 2, '.', '') === number_format((float) $input['accuracy_meters'], 2, '.', '')
                        && CarbonImmutable::parse($previous->location_captured_at, 'UTC')->equalTo($capturedAt),
                        409, 'Permintaan konfirmasi berbeda. Perbarui beranda.');

                    return $this->projection($previous, true);
                }
                abort_unless($session->status === 'open', 409, 'Sesi absensi sudah ditutup.');
                $attendance = DB::table('attendance_events')->where('work_session_id', $session->id)->pluck('event_type');
                abort_unless($attendance->contains('clock_in') && ! $attendance->contains('clock_out'), 409, 'Sesi absensi tidak tersedia untuk konfirmasi.');
                $events = DB::table('service_events')->where('work_session_service_id', $selected->id)->get()->keyBy('event_type');
                abort_if($events->has($eventType), 409, 'Konfirmasi '.$verb.' sudah tercatat. Perbarui beranda.');
                abort_if($phase === 'departure' && DB::table('boarding_exceptions')->where('work_session_service_id', $selected->id)->exists(), 409, 'Berangkat sudah disahkan GA/IT. Perbarui beranda.');
                $driveIn = $events->get('drive_in');
                abort_unless($driveIn, 409, 'Drive In layanan belum tercatat.');
                $recordedAt = CarbonImmutable::now('UTC');
                abort_if($recordedAt->lessThan(CarbonImmutable::parse($driveIn->recorded_at, 'UTC')), 409, 'Waktu keberangkatan belum valid. Hubungi GA.');
                $age = $capturedAt->diffInSeconds($recordedAt, false);
                if ($age > config('gps.max_fix_age_seconds') || $age < -config('gps.future_tolerance_seconds')) {
                    throw ValidationException::withMessages(['captured_at' => 'Posisi GPS sudah tidak mutakhir. Ambil lokasi kembali.']);
                }
                $time = $recordedAt->format('Y-m-d H:i:s.u');
                $eventId = DB::table('service_events')->insertGetId([
                    'work_session_service_id' => $selected->id, 'recorded_by_user_id' => $actor->id, 'event_type' => $eventType,
                    'idempotency_key' => $input['idempotency_key'], 'recorded_at' => $time, 'received_at' => $receivedAt->format('Y-m-d H:i:s.u'),
                    'latitude' => $input['latitude'], 'longitude' => $input['longitude'], 'accuracy_meters' => $input['accuracy_meters'],
                    'location_captured_at' => $capturedAt->format('Y-m-d H:i:s.u'), 'recorded_offline' => false, 'created_at' => $time,
                ]);
                DB::table('work_sessions')->where('id', $session->id)->update(['lock_version' => $session->lock_version + 1, 'updated_at' => $time]);
                AuditLog::create([
                    'actor_user_id' => $actor->id, 'actor_role' => $actor->role, 'action' => 'service.'.$phase.'.'.$eventType,
                    'subject_type' => 'App\\Models\\WorkSessionService', 'subject_id' => $selected->id,
                    'after_values' => ['service_event_id' => $eventId, 'recorded_at' => $recordedAt->toISOString()],
                    'ip_address' => $ipAddress, 'user_agent' => $userAgent, 'occurred_at' => $recordedAt,
                ]);

                return $this->projection(DB::table('service_events')->find($eventId), false);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Konfirmasi sudah diproses. Perbarui beranda.');
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private function projection(object $event, bool $replayed): array
    {
        return ['id' => (string) $event->id, 'service_id' => (string) $event->work_session_service_id,
            'confirmed_at' => CarbonImmutable::parse($event->recorded_at, 'UTC')->toISOString(),
            ($event->event_type === 'user_boarded' ? 'boarded_at' : 'dropped_off_at') => CarbonImmutable::parse($event->recorded_at, 'UTC')->toISOString(), 'replayed' => $replayed];
    }
}
