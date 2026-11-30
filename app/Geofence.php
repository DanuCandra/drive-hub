<?php

namespace App;

use App\Models\Location;
use Illuminate\Support\Collection;

class Geofence
{
    public function distance(float $latitude, float $longitude, float $targetLatitude, float $targetLongitude): float
    {
        $latitudeDelta = deg2rad($targetLatitude - $latitude);
        $longitudeDelta = deg2rad($targetLongitude - $longitude);
        $haversine = sin($latitudeDelta / 2) ** 2
            + cos(deg2rad($latitude)) * cos(deg2rad($targetLatitude)) * sin($longitudeDelta / 2) ** 2;

        return 6371008.8 * 2 * asin(sqrt(max(0, min(1, $haversine))));
    }

    /**
     * @param  Collection<int, Location>  $locations
     * @return array{status: string, location: ?array<string, mixed>}
     */
    public function check(float $latitude, float $longitude, float $accuracy, Collection $locations): array
    {
        $ranked = $locations->map(function (Location $location) use ($latitude, $longitude, $accuracy): array {
            $distance = $this->distance($latitude, $longitude, (float) $location->latitude, (float) $location->longitude);
            $inside = $distance <= $location->radius_meters;
            $uncertain = $accuracy > 0 && abs($distance - $location->radius_meters) <= $accuracy;

            return [
                'id' => (string) $location->id,
                'name' => $location->name,
                'type' => $location->type,
                'distance_meters' => round($distance, 2),
                'radius_meters' => $location->radius_meters,
                'inside_radius' => $inside,
                'accuracy_overlaps_boundary' => $uncertain,
                'contained' => $inside && ! $uncertain,
                'distance' => $distance,
            ];
        })->sort(fn (array $left, array $right): int => [! $left['contained'], ! $left['accuracy_overlaps_boundary'], ! $left['inside_radius'], $left['distance'], (int) $left['id']] <=> [! $right['contained'], ! $right['accuracy_overlaps_boundary'], ! $right['inside_radius'], $right['distance'], (int) $right['id']]);
        $nearest = $ranked->first();
        if ($nearest === null) {
            return ['status' => 'unconfigured', 'location' => null];
        }
        $status = $nearest['contained'] ? 'inside' : ($nearest['accuracy_overlaps_boundary'] ? 'uncertain' : 'outside');
        unset($nearest['contained'], $nearest['distance']);

        return ['status' => $status, 'location' => $nearest];
    }
}
