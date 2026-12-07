<?php

namespace App\Http\Resources\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminAttendanceReportResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $driver = ['id' => (string) $this->driver_id, 'name' => $this->driver_name, 'nik' => $this->driver_nik];
        $duration = $this->duration_minutes === null ? null : (int) $this->duration_minutes;
        if (isset($this->work_days)) {
            return ['driver' => $driver, 'work_days' => (int) $this->work_days, 'open_days' => (int) $this->open_days, 'duration_minutes' => $duration];
        }

        return [
            'id' => (string) $this->id,
            'driver' => $driver,
            'service_date' => substr($this->service_date, 0, 10),
            'status' => $this->status,
            'start_at' => $this->timestamp($this->recognized_start_at),
            'end_at' => $this->timestamp($this->recognized_end_at),
            'duration_minutes' => $duration,
            'clock_in_location' => $this->clock_in_location,
            'clock_out_location' => $this->clock_out_location,
            'clock_out_by' => $this->clock_out_by,
            'clock_out_role' => $this->clock_out_role,
            'destination' => $this->destination_type,
            'corrected' => (bool) ($this->correction_count ?? false),
        ];
    }

    private function timestamp(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toISOString();
    }
}
