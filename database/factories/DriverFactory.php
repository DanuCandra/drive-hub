<?php

namespace Database\Factories;

use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Driver> */
class DriverFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->driver(),
            'default_vehicle_id' => Vehicle::factory(),
            'default_origin_type' => 'AST',
            'default_return_destination_type' => 'AST',
            'default_passenger_id' => null,
        ];
    }

    public function mess(): static
    {
        return $this->state(fn (array $attributes): array => [
            'default_origin_type' => 'MESS',
            'default_return_destination_type' => 'MESS',
        ]);
    }
}
