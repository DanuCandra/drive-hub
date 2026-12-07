<?php

namespace Database\Factories;

use App\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Location> */
class LocationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => 'LOC-'.fake()->unique()->numerify('######'),
            'name' => 'AST',
            'type' => 'AST',
            'latitude' => -6.9,
            'longitude' => 110.4,
            'radius_meters' => 150,
        ];
    }

    public function mess(): static
    {
        return $this->state(fn (array $attributes): array => [
            'name' => 'MESS', 'type' => 'MESS', 'radius_meters' => 100,
        ]);
    }
}
