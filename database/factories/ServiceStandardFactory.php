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
            'outbound_minutes' => 30,
            'return_minutes' => 45,
            'created_by_user_id' => User::factory()->ga(),
        ];
    }
}
