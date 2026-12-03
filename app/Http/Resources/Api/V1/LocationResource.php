<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Location;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LocationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => (string) $this->id, ...self::values($this->resource), 'revision' => self::revision($this->resource)];
    }

    /** @return array<string, mixed> */
    private static function values(Location $location): array
    {
        return [...$location->only(['code', 'name', 'type', 'latitude', 'longitude', 'radius_meters', 'clock_in_window_minutes', 'return_late_tolerance_minutes', 'timezone']), 'clock_in_time' => substr((string) $location->clock_in_time, 0, 5)];
    }

    public static function revision(Location $location): string
    {
        return hash_hmac('sha256', json_encode(['id' => (string) $location->id, ...self::values($location)], JSON_THROW_ON_ERROR), config('app.key'));
    }
}
