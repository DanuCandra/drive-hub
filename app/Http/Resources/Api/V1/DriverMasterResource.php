<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Driver;
use App\Models\Passenger;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DriverMasterResource extends JsonResource
{
    /** @return array<string,mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => (string) $this->id, 'user_id' => (string) $this->user_id, 'nik' => $this->user->nik, 'name' => $this->user->name,
            'default_vehicle_id' => $this->default_vehicle_id === null ? null : (string) $this->default_vehicle_id,
            'default_vehicle_origin' => $this->default_vehicle_origin,
            'default_vehicle' => $this->defaultVehicle ? ['id' => (string) $this->defaultVehicle->id, 'plate_number' => $this->defaultVehicle->plate_number, 'brand' => $this->defaultVehicle->brand, 'model' => $this->defaultVehicle->model] : null,
            'default_users' => $this->defaultForPassengers->map(fn (Passenger $passenger): array => ['id' => (string) $passenger->id, 'nik' => $passenger->user->nik, 'name' => $passenger->user->name])->values()->all(),
            'revision' => self::revision($this->resource)];
    }

    public static function revision(Driver $driver): string
    {
        return hash_hmac('sha256', json_encode($driver->only(['id', 'user_id', 'default_vehicle_id', 'default_vehicle_origin']), JSON_THROW_ON_ERROR), config('app.key'));
    }
}
