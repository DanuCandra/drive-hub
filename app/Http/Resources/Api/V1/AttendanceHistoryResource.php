<?php

namespace App\Http\Resources\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceHistoryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $snapshot = $this->selection_snapshot === null ? [] : json_decode($this->selection_snapshot, true, flags: JSON_THROW_ON_ERROR);
        $role = $request->user()->role;
        $data = [
            'id' => (string) $this->id,
            'day' => (string) $this->service_date,
            'clock_out_at' => $this->time(match ($role) {
                'driver' => $this->recognized_end_at,
                'user' => $this->actual_end_at ?? $this->recognized_end_at,
                'security' => $this->actual_end_at,
            }),
            'clock_out_location' => $this->clock_out_location,
            'vehicle' => isset($snapshot['plate_number']) ? [
                'model' => trim(($snapshot['brand'] ?? '').' '.($snapshot['model'] ?? '')),
                'plate_number' => $snapshot['plate_number'],
            ] : null,
        ];

        return $data + match ($role) {
            'driver' => [
                'clock_in_at' => $this->time($this->recognized_start_at),
                'clock_in_location' => $this->clock_in_location,
                'duration_minutes' => $this->recognized_duration_minutes === null ? null : (int) $this->recognized_duration_minutes,
                'corrected' => (bool) $this->has_correction,
                'recipient_name' => match ($this->destination_type) {
                    'AST' => 'Security',
                    'MESS' => $snapshot['user_name'] ?? null,
                    default => null,
                },
            ],
            'user' => [
                'driver_name' => $snapshot['driver_name'] ?? null,
                'assigned_at' => $this->time($this->selected_at),
                'closed_by_admin' => $this->recognized_end_at !== null && $this->actual_end_at === null,
            ],
            'security' => [
                'driver_name' => $this->driver_name,
                'driver_nik' => $this->driver_nik,
            ],
        };
    }

    private function time(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toISOString();
    }
}
