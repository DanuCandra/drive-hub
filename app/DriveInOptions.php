<?php

namespace App;

use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class DriveInOptions
{
    public function __construct(private DriveInAvailability $availability, private ReturnServiceGate $gate) {}

    /** @return array<string, mixed> */
    public function forDriver(Driver $driver, string $phase = 'departure', ?int $sessionId = null): array
    {
        $availability = $this->availability;
        $defaultVehicle = $driver->default_vehicle_id;
        if ($phase === 'return') {
            $session = DB::table('work_sessions')->where('id', $sessionId)->where('driver_id', $driver->id)->first();
            abort_unless($session, 404, 'Sesi absensi tidak ditemukan.');
            abort_if(DB::table('work_session_services')->where('work_session_id', $session->id)->where('phase', 'return')->exists(), 409, 'Drive In Pulang sudah tercatat.');
            abort_unless($this->gate->canStart($session), 409, 'Selesaikan Berangkat terlebih dahulu.');
            $defaultVehicle = $availability->vehicles()->where('session.id', $session->id)->value('held.vehicle_id') ?? $defaultVehicle;
        }
        $busyVehicles = $availability->vehicles()->where('session.id', '!=', $sessionId ?? 0)->pluck('held.vehicle_id')->all();
        $busyPassengers = $availability->passengers($phase)->pluck('held.passenger_id')->all();
        $passengers = Passenger::whereHas('user', fn (Builder $query): Builder => $query->where('role', 'user')->where('is_active', true))
            ->with(['user:id,name,nik', 'serviceStandard', 'messLocation:id,name,type'])->orderBy('id')->get()
            ->filter(fn (Passenger $person): bool => $person->default_origin_type === 'AST' || $person->messLocation?->type === 'MESS');
        $eligibleDefaults = $passengers->filter(fn (Passenger $person): bool => $person->default_driver_id === $driver->id && ! in_array($person->id, $busyPassengers))->pluck('id');
        $preferredPassenger = DB::table('work_session_services as service')
            ->join('work_sessions as session', 'session.id', '=', 'service.work_session_id')
            ->join('service_events as drive_in', 'drive_in.work_session_service_id', '=', 'service.id')
            ->join('service_events as confirmed', 'confirmed.work_session_service_id', '=', 'service.id')
            ->where('session.driver_id', $driver->id)->where('session.status', '!=', 'cancelled')
            ->where('service.phase', $phase)->whereIn('service.passenger_id', $eligibleDefaults)
            ->where('drive_in.event_type', 'drive_in')->where('confirmed.event_type', $phase === 'return' ? 'user_dropped_off' : 'user_boarded')
            ->whereColumn('confirmed.recorded_at', '>=', 'drive_in.recorded_at')
            ->where('confirmed.recorded_at', '<=', now('UTC')->format('Y-m-d H:i:s.u'))
            ->orderByDesc('confirmed.recorded_at')->orderByDesc('service.id')->value('service.passenger_id');

        return [
            'default_vehicle_id' => $defaultVehicle === null ? null : (string) $defaultVehicle,
            'preferred_passenger_id' => $preferredPassenger === null ? null : (string) $preferredPassenger,
            'passengers' => $passengers->sortBy(fn (Passenger $person): int => $person->default_driver_id === $driver->id ? 0 : 1)->map(fn (Passenger $person): array => [
                'id' => (string) $person->id, 'name' => $person->user->name, 'nik' => $person->user->nik,
                'origin_type' => $person->default_origin_type, 'mess_location_id' => $person->mess_location_id === null ? null : (string) $person->mess_location_id,
                'pickup_time' => $person->pickup_time === null ? null : substr($person->pickup_time, 0, 5),
                'outbound_minutes' => $person->serviceStandard?->outbound_minutes,
                'return_minutes' => $person->default_origin_type === 'AST' ? $person->serviceStandard?->return_minutes : null,
                'is_default' => $person->default_driver_id === $driver->id, 'available' => ! in_array($person->id, $busyPassengers),
            ])->values()->all(),
            'messes' => Location::where('type', 'MESS')->orderBy('name')->get(['id', 'name'])->map(fn (Location $site): array => ['id' => (string) $site->id, 'name' => $site->name])->all(),
            'vehicles' => Vehicle::orderBy('plate_number')->get()->map(fn (Vehicle $vehicle): array => [
                'id' => (string) $vehicle->id, 'plate_number' => $vehicle->plate_number, 'brand' => $vehicle->brand, 'model' => $vehicle->model,
                'available' => ! in_array($vehicle->id, $busyVehicles),
                'is_default' => $vehicle->id === $driver->default_vehicle_id,
            ])->all(),
        ];
    }
}
