<?php

namespace Database\Factories;

use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Vehicle> */
class VehicleFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'plate_number' => 'H '.fake()->unique()->numerify('####').' TS',
            'brand' => 'Toyota',
            'model' => 'Avanza',
        ];
    }
}
