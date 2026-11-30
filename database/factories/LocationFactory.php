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
            'clock_in_time' => '05:30:00',
            'timezone' => 'Asia/Jakarta',
            'created_by_user_id' => null,
        ];
    }

    public function mess(): static
    {
        return $this->state(fn (array $attributes): array => [
            'name' => 'MESS', 'type' => 'MESS', 'clock_in_time' => '06:00:00', 'radius_meters' => 100,
        ]);
    }
}
