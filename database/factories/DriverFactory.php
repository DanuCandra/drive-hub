<?php

namespace Database\Factories;

use App\Models\Driver;
use App\Models\Passenger;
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
        ];
    }

    public function withDefaultPassenger(): static
    {
        return $this->has(Passenger::factory(), 'defaultForPassengers');
    }
}
