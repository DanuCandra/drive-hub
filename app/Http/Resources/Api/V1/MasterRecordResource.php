<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Driver;
use App\Models\Passenger;
use App\Models\ServiceStandard;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class MasterRecordResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $record = $this->resource;
        $fields = match (true) {
            $record instanceof User => ['nik', 'name', 'email', 'role', 'is_active'],
            $record instanceof Driver => ['user_id', 'default_vehicle_id', 'default_passenger_id', 'default_origin_type', 'default_return_destination_type'],
            $record instanceof Passenger => ['user_id', 'default_driver_id', 'default_origin_type'],
            $record instanceof ServiceStandard => ['passenger_id', 'origin_type', 'version', 'pickup_time', 'timezone', 'outbound_minutes', 'return_minutes', 'is_active'],
            default => ['plate_number', 'name', 'vehicle_type', 'is_active'],
        };
        $data = $record->only($fields);
        foreach (['user_id', 'default_vehicle_id', 'default_passenger_id', 'default_driver_id', 'passenger_id'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== null) {
                $data[$key] = (string) $data[$key];
            }
        }
        if ($record instanceof Driver || $record instanceof Passenger) {
            $data['name'] = $record->user->name;
            $data['nik'] = $record->user->nik;
            $data['is_active'] = $record->user->is_active;
        }
        if ($record instanceof ServiceStandard) {
            $data['name'] = $record->passenger->user->name;
            $data['pickup_time'] = substr((string) $record->pickup_time, 0, 5);
        }
        if ($record instanceof Driver) {
            $data['default_vehicle_name'] = $record->defaultVehicle?->plate_number;
            $data['default_passenger_name'] = $record->defaultPassenger?->user?->name;
        }
        if ($record instanceof Passenger) {
            $data['default_driver_name'] = $record->defaultDriver?->user?->name;
        }

        return ['id' => (string) $record->getKey(), ...$data, 'revision' => self::revision($record)];
    }

    public static function revision(Model $record): string
    {
        $values = Arr::except($record->attributesToArray(), ['password', 'remember_token']);
        ksort($values);

        return hash('sha256', json_encode($values, JSON_THROW_ON_ERROR));
    }
}
