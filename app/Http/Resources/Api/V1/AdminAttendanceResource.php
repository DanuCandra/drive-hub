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
        $clockInLocation = $this->location($this->clock_in_snapshot);
        $clockOutLocation = $this->location($this->clock_out_snapshot);

        return [
            'id' => (string) $this->id,
            'service_date' => substr($this->service_date, 0, 10),
            'driver' => ['id' => (string) $this->driver_id, 'name' => $this->driver_name, 'nik' => $this->driver_nik],
            'status' => $this->status,
            'early_status' => $this->early_status,
            'return_comparison' => $this->return_comparison,
            'clock_in_at' => $this->timestamp($this->clock_in_at),
            'clock_out_at' => $this->timestamp($this->clock_out_at),
            'start_at' => $this->timestamp($this->recognized_start_at),
            'end_at' => $this->timestamp($this->recognized_end_at),
            'duration_minutes' => $this->recognized_duration_minutes === null ? null : (int) $this->recognized_duration_minutes,
            'clock_in_location' => $clockInLocation['name'],
            'clock_out_location' => $clockOutLocation['name'],
            'clock_in_location_status' => $clockInLocation['status'],
            'clock_out_location_status' => $clockOutLocation['status'],
        ];
    }

    private function timestamp(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toISOString();
    }

    /** @return array{name: ?string, status: ?string} */
    private function location(?string $value): array
    {
        $snapshot = $value === null ? [] : json_decode($value, true, flags: JSON_THROW_ON_ERROR);

        return [
            'name' => $snapshot['location']['name'] ?? $snapshot['name'] ?? null,
            'status' => $snapshot['status'] ?? null,
        ];
    }
}
