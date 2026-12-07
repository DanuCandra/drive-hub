<?php

namespace App\Http\Resources\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ActiveWorkSessionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $destination = $this->destination_type;
        $snapshot = $destination === null ? [] : json_decode($this->selection_snapshot, true, flags: JSON_THROW_ON_ERROR);

        return [
            'id' => (string) $this->id,
            'service_date' => substr($this->service_date, 0, 10),
            'driver_name' => $this->driver_name,
            'driver_nik' => $this->driver_nik,
            'clock_in_at' => $this->clock_in_at === null ? null : CarbonImmutable::parse($this->clock_in_at, 'UTC')->toISOString(),
            'clock_in_location' => $this->clock_in_location,
            'status' => $destination === null ? 'working' : 'waiting',
            'needs_review' => (bool) $this->needs_review,
            'destination' => $destination,
            'clock_out_by' => $destination === 'AST' ? 'Security' : ($snapshot['user_name'] ?? null),
            'vehicle_model' => $snapshot['model'] ?? null,
            'plate_number' => $snapshot['plate_number'] ?? null,
        ];
    }
}
