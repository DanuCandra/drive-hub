<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Passenger> */
class PassengerFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->passenger(),
            'default_driver_id' => null,
            'default_origin_type' => 'AST',
            'mess_location_id' => null,
            'pickup_time' => '06:00:00',
        ];
    }

    public function mess(): static
    {
        return $this->state(fn (array $attributes): array => [
            'default_origin_type' => 'MESS',
            'mess_location_id' => $attributes['mess_location_id'] ?? Location::factory()->mess(),
        ]);
    }
}
