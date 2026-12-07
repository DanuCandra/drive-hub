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
            $pin = [(float) $location->latitude, (float) $location->longitude];
            $distance = $this->distance($latitude, $longitude, $pin[0], $pin[1]);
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
                'pin' => $pin,
            ];
        })->sort(fn (array $left, array $right): int => [! $left['contained'], ! $left['accuracy_overlaps_boundary'], ! $left['inside_radius'], $left['distance'], (int) $left['id']] <=> [! $right['contained'], ! $right['accuracy_overlaps_boundary'], ! $right['inside_radius'], $right['distance'], (int) $right['id']]);
        $nearest = $ranked->first();
        if ($nearest === null) {
            return ['status' => 'unconfigured', 'location' => null];
        }
        if ($nearest['contained'] && $ranked->contains(fn (array $candidate): bool => $candidate['id'] !== $nearest['id']
            && $candidate['inside_radius'] && $candidate['pin'] === $nearest['pin'])) {
            return ['status' => 'ambiguous', 'location' => null];
        }
        $status = $nearest['contained'] ? 'inside' : ($nearest['accuracy_overlaps_boundary'] ? 'uncertain' : 'outside');
        unset($nearest['contained'], $nearest['distance'], $nearest['pin']);

        return ['status' => $status, 'location' => $nearest];
    }
}
