<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Passenger;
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
            'revision' => self::revision($this->resource),
        ];
    }

    public static function revision(Passenger $record): string
    {
        return hash_hmac('sha256', json_encode($record->only(['id', 'user_id', 'default_driver_id']), JSON_THROW_ON_ERROR), config('app.key'));
    }
}
