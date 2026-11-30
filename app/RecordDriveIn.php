<?php

namespace App;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordDriveIn
{
    public function __construct(private DriveInAvailability $availability, private ReturnServiceGate $gate) {}

    /** @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function handle(int $actorId, array $input, string $phase, ?string $ipAddress, ?string $userAgent): array
    {
        $availability = $this->availability;
        $gate = $this->gate;
        $receivedAt = CarbonImmutable::now('UTC');
        $capturedAt = CarbonImmutable::parse($input['captured_at'], 'UTC');
        try {
            $result = DB::transaction(function () use ($input, $receivedAt, $capturedAt, $actorId, $availability, $gate, $phase, $ipAddress, $userAgent): array {
                $actor = User::lockForUpdate()->findOrFail($actorId);
                abort_unless($actor->is_active && $actor->role === 'driver', 403);
                $driver = Driver::where('user_id', $actor->id)->lockForUpdate()->first();
                abort_unless($driver, 422, 'Profil Driver belum diatur.');
                $session = DB::table('work_sessions')->where('id', $input['work_session_id'])->where('driver_id', $driver->id)->lockForUpdate()->first();
                abort_unless($session, 404, 'Sesi absensi tidak ditemukan.');
                $previous = DB::table('service_events')->where('idempotency_key', $input['idempotency_key'])->first();
                if ($previous) {
                    $service = DB::table('work_session_services')->where('id', $previous->work_session_service_id)->where('work_session_id', $session->id)->where('phase', $phase)->first();
                    $snapshot = $service ? json_decode($service->selection_snapshot, true, flags: JSON_THROW_ON_ERROR) : [];
                    abort_unless($service && (int) $previous->recorded_by_user_id === $actor->id && $previous->event_type === 'drive_in'
                        && (int) $service->passenger_id === (int) $input['passenger_id'] && (int) $service->vehicle_id === (int) $input['vehicle_id']
                        && $service->origin_type === $input['origin_type'] && (string) ($snapshot['mess_location_id'] ?? '') === (string) ($input['mess_location_id'] ?? '')
                        && number_format((float) $previous->latitude, 7, '.', '') === number_format((float) $input['latitude'], 7, '.', '')
                        && number_format((float) $previous->longitude, 7, '.', '') === number_format((float) $input['longitude'], 7, '.', '')
                        && number_format((float) $previous->accuracy_meters, 2, '.', '') === number_format((float) $input['accuracy_meters'], 2, '.', '')
                        && CarbonImmutable::parse($previous->location_captured_at, 'UTC')->equalTo($capturedAt),
                        409, 'Permintaan Drive In berbeda. Perbarui layanan.');

                    return $this->projection($service, $previous, true);
                }
                abort_unless($session->status === 'open' && DB::table('attendance_events')->where('work_session_id', $session->id)->where('event_type', 'clock_in')->exists(), 409, 'Absen Masuk terlebih dahulu.');
                abort_if(DB::table('attendance_events')->where('work_session_id', $session->id)->where('event_type', 'clock_out')->exists(), 409, 'Sesi absensi sudah ditutup.');
                abort_if(DB::table('work_session_services')->where('work_session_id', $session->id)->where('phase', $phase)->exists(), 409, 'Drive In layanan sudah tercatat.');
                $boarding = $phase === 'return' ? $gate->boarding((int) $session->id) : null;
                abort_if($phase === 'return' && ! $boarding, 409, 'Selesaikan Berangkat: User belum mengonfirmasi naik.');
                $vehicle = Vehicle::lockForUpdate()->find($input['vehicle_id']);
                if (! $vehicle) {
                    throw ValidationException::withMessages(['vehicle_id' => 'Kendaraan tidak ditemukan.']);
                }
                if ($availability->vehicles()->where('held.vehicle_id', $vehicle->id)->where('session.id', '!=', $session->id)->exists()) {
                    throw ValidationException::withMessages(['vehicle_id' => 'Kendaraan sedang digunakan. Pilih kendaraan lain.']);
                }
                $passengerAccountId = Passenger::whereKey($input['passenger_id'])->value('user_id');
                $passengerAccount = $passengerAccountId ? User::lockForUpdate()->find($passengerAccountId) : null;
                $passenger = Passenger::whereKey($input['passenger_id'])->lockForUpdate()->first();
                if (! $passenger || ! $passengerAccount || $passenger->user_id !== $passengerAccount->id || ! $passengerAccount->is_active || $passengerAccount->role !== 'user') {
                    throw ValidationException::withMessages(['passenger_id' => 'User tidak tersedia. Pilih User lain.']);
                }
                if ($passenger->default_origin_type !== $input['origin_type'] || ($input['origin_type'] === 'MESS' && (int) $passenger->mess_location_id !== (int) $input['mess_location_id'])) {
                    throw ValidationException::withMessages(['passenger_id' => 'User tidak sesuai asal kendaraan atau MESS yang dipilih.']);
                }
                $mess = $input['origin_type'] === 'MESS' ? Location::where('type', 'MESS')->sharedLock()->find($input['mess_location_id']) : null;
                if ($input['origin_type'] === 'MESS' && ! $mess) {
                    throw ValidationException::withMessages(['mess_location_id' => 'MESS tidak tersedia.']);
                }
                if ($availability->passengers($phase)->where('held.passenger_id', $passenger->id)->exists()) {
                    throw ValidationException::withMessages(['passenger_id' => 'User sedang dilayani Driver lain.']);
                }
                $standard = DB::table('service_standards')->where('passenger_id', $passenger->id)->sharedLock()->first();
                $recordedAt = CarbonImmutable::now('UTC');
                $age = $capturedAt->diffInSeconds($recordedAt, false);
                if ($age > config('gps.max_fix_age_seconds') || $age < -config('gps.future_tolerance_seconds')) {
                    throw ValidationException::withMessages(['captured_at' => 'Posisi GPS sudah tidak mutakhir. Ambil lokasi kembali.']);
                }
                $pickup = $phase === 'return' || $passenger->pickup_time === null ? null : CarbonImmutable::parse(substr($session->service_date, 0, 10).' '.$passenger->pickup_time, $session->timezone)->utc();
                $planned = $input['origin_type'] === 'MESS' ? $pickup : ($standard?->outbound_minutes === null ? null : $pickup?->subMinutes((int) $standard->outbound_minutes));
                $snapshot = [
                    'user_name' => $passengerAccount->name, 'user_nik' => $passengerAccount->nik,
                    'driver_name' => $actor->name, 'plate_number' => $vehicle->plate_number, 'brand' => $vehicle->brand, 'model' => $vehicle->model,
                    'origin_type' => $input['origin_type'], 'mess_location_id' => $mess?->id, 'mess_name' => $mess?->name,
                    'pickup_time' => $passenger->pickup_time, 'outbound_minutes' => $standard?->outbound_minutes,
                    'expected_departure_at' => $planned?->toISOString(),
                    'return_minutes' => $passenger->default_origin_type === 'AST' ? $standard?->return_minutes : null,
                    ...($boarding ? ['departure_service_id' => $boarding->departure_service_id, 'boarding_event_id' => $boarding->id] : []),
                ];
                $time = $recordedAt->format('Y-m-d H:i:s.u');
                $serviceId = DB::table('work_session_services')->insertGetId([
                    'work_session_id' => $session->id, 'phase' => $phase, 'passenger_id' => $passenger->id,
                    'vehicle_id' => $vehicle->id, 'origin_type' => $input['origin_type'], 'selected_by_user_id' => $actor->id,
                    'selected_at' => $time, 'expected_pickup_at' => $pickup?->format('Y-m-d H:i:s.u'),
                    'selection_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'created_at' => $time, 'updated_at' => $time,
                ]);
                $eventId = DB::table('service_events')->insertGetId([
                    'work_session_service_id' => $serviceId, 'recorded_by_user_id' => $actor->id, 'event_type' => 'drive_in',
                    'idempotency_key' => $input['idempotency_key'], 'recorded_at' => $time, 'received_at' => $receivedAt->format('Y-m-d H:i:s.u'),
                    'latitude' => $input['latitude'], 'longitude' => $input['longitude'], 'accuracy_meters' => $input['accuracy_meters'],
                    'location_captured_at' => $capturedAt->format('Y-m-d H:i:s.u'), 'recorded_offline' => false, 'created_at' => $time,
                ]);
                DB::table('work_sessions')->where('id', $session->id)->update(['lock_version' => $session->lock_version + 1, 'updated_at' => $time]);
                AuditLog::create([
                    'actor_user_id' => $actor->id, 'actor_role' => $actor->role, 'action' => 'service.'.$phase.'.drive_in',
                    'subject_type' => 'App\\Models\\WorkSessionService', 'subject_id' => $serviceId,
                    'after_values' => $snapshot + ['service_event_id' => $eventId, 'recorded_at' => $recordedAt->toISOString()],
                    'ip_address' => $ipAddress, 'user_agent' => $userAgent, 'occurred_at' => $recordedAt,
                ]);

                return $this->projection(DB::table('work_session_services')->find($serviceId), DB::table('service_events')->find($eventId), false);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Drive In sudah diproses. Perbarui layanan.');
        }

        return $result;
    }

    /** @return array<string, mixed> */
    private function projection(object $service, object $event, bool $replayed): array
    {
        $snapshot = json_decode($service->selection_snapshot, true, flags: JSON_THROW_ON_ERROR);

        return ['id' => (string) $service->id, 'work_session_id' => (string) $service->work_session_id, 'phase' => $service->phase,
            'recorded_at' => CarbonImmutable::parse($event->recorded_at, 'UTC')->toISOString(), 'replayed' => $replayed,
            'user_name' => $snapshot['user_name'], 'plate_number' => $snapshot['plate_number']];
    }
}
