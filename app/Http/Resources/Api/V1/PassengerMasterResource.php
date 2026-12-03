<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Passenger;
use App\PassengerStandardSettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PassengerMasterResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'user_id' => (string) $this->user_id,
            'nik' => $this->user->nik,
            'name' => $this->user->name,
            'default_driver_id' => $this->default_driver_id === null ? null : (string) $this->default_driver_id,
            'default_driver' => $this->defaultDriver ? ['id' => (string) $this->defaultDriver->id, 'name' => $this->defaultDriver->user->name, 'nik' => $this->defaultDriver->user->nik] : null,
            'default_origin_type' => $this->default_origin_type,
            'mess_location_id' => $this->mess_location_id === null ? null : (string) $this->mess_location_id,
            'mess_location' => $this->messLocation ? ['id' => (string) $this->messLocation->id, 'name' => $this->messLocation->name] : null,
            'pickup_time' => $this->pickup_time === null ? null : substr((string) $this->pickup_time, 0, 5),
            'standard' => $this->when($this->resource->relationLoaded('serviceStandard'), fn (): array => [
                'outbound_minutes' => $this->default_origin_type === 'AST' ? $this->serviceStandard?->outbound_minutes : null,
                'return_minutes' => $this->default_origin_type === 'AST' ? $this->serviceStandard?->return_minutes : null,
                'revision' => PassengerStandardSettings::revision($this->resource, $this->serviceStandard),
            ]),
            'revision' => self::revision($this->resource),
        ];
    }

    public static function revision(Passenger $record): string
    {
        return hash_hmac('sha256', json_encode([...$record->only(['id', 'user_id', 'default_driver_id', 'default_origin_type', 'mess_location_id']), 'pickup_time' => $record->pickup_time === null ? null : substr((string) $record->pickup_time, 0, 5)], JSON_THROW_ON_ERROR), config('app.key'));
    }
}
