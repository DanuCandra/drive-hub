<?php

namespace App\Http\Resources\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminAttendanceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $vehicle = $this->vehicle_id === null ? null : json_decode($this->selection_snapshot, true, flags: JSON_THROW_ON_ERROR);

        return [
            'id' => (string) $this->id,
            'service_date' => substr($this->service_date, 0, 10),
            'driver' => ['id' => (string) $this->driver_id, 'name' => $this->driver_name, 'nik' => $this->driver_nik],
            'status' => $this->recognized_end_at === null ? 'open' : 'completed',
            'clock_in_at' => $this->timestamp($this->clock_in_at),
            'clock_out_at' => $this->timestamp($this->clock_out_at),
            'start_at' => $this->timestamp($this->recognized_start_at),
            'end_at' => $this->timestamp($this->recognized_end_at),
            'duration_minutes' => $this->recognized_duration_minutes === null ? null : (int) $this->recognized_duration_minutes,
            'clock_in_location' => $this->clock_in_location,
            'clock_out_location' => $this->clock_out_location,
            'destination' => $this->destination_type,
            'vehicle' => $vehicle === null ? null : [
                'id' => (string) $this->vehicle_id,
                'model' => $vehicle['model'] ?? null,
                'plate_number' => $vehicle['plate_number'] ?? null,
            ],
        ];
    }

    private function timestamp(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toISOString();
    }
}
