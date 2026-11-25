<?php

namespace Database\Factories;

use App\Models\Passenger;
use App\Models\ServiceStandard;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ServiceStandard> */
class ServiceStandardFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'passenger_id' => Passenger::factory(),
            'origin_type' => 'AST',

            'version' => 1,
            'pickup_time' => '06:00:00',
            'timezone' => 'Asia/Jakarta',
            'outbound_minutes' => 30,
            'return_minutes' => 45,

            'is_active' => true,
            'created_by_user_id' => User::factory()->ga(),
        ];
    }

    public function mess(): static
    {
        return $this->state(fn (array $attributes): array => [
            'origin_type' => 'MESS',

            'outbound_minutes' => null,
            'return_minutes' => null,
        ]);
    }
}
