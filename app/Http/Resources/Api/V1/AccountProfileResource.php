<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Passenger;
use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AccountProfileResource extends JsonResource
{
    /** @return array{role: string, driver: ?array<string, mixed>, passenger: ?array<string, mixed>} */
    public function toArray(Request $request): array
    {
        $driver = $this->resource->role === 'driver' ? $this->resource->driver : null;
        $passenger = $this->resource->role === 'user' ? $this->resource->passenger : null;

        return [
            'role' => $this->resource->role,
            'driver' => $driver === null ? null : [
                'id' => (string) $driver->id,
                'default_vehicle' => $this->vehicle($driver->defaultVehicle),
                'default_passengers' => $driver->defaultForPassengers->sortBy('id')->map(fn (Passenger $passenger): array => [
                    'id' => (string) $passenger->id,
                    'nik' => (string) $passenger->user->nik,
                    'name' => $passenger->user->name,
                    'origin_type' => $passenger->default_origin_type,
                    'mess_name' => $passenger->messLocation?->name,
                ])->values()->all(),
            ],
            'passenger' => $passenger === null ? null : [
                'id' => (string) $passenger->id,
                'origin_type' => $passenger->default_origin_type,
                'pickup_time' => $passenger->pickup_time === null ? null : substr($passenger->pickup_time, 0, 5),
                'mess' => $passenger->messLocation === null ? null : [
                    'id' => (string) $passenger->messLocation->id,
                    'name' => $passenger->messLocation->name,
                ],
                'default_driver' => $passenger->defaultDriver === null ? null : [
                    'id' => (string) $passenger->defaultDriver->id,
                    'nik' => (string) $passenger->defaultDriver->user->nik,
                    'name' => $passenger->defaultDriver->user->name,
                    'default_vehicle' => $this->vehicle($passenger->defaultDriver->defaultVehicle),
                ],
            ],
        ];
    }

    /** @return array{id: string, plate_number: string, brand: string, model: string}|null */
    private function vehicle(?Vehicle $vehicle): ?array
    {
        return $vehicle === null ? null : [
            'id' => (string) $vehicle->id,
            'plate_number' => $vehicle->plate_number,
            'brand' => $vehicle->brand,
            'model' => $vehicle->model,
        ];
    }
}
