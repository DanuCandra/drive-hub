<?php

namespace Database\Factories;

use App\Models\Driver;
use App\Models\WorkSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkSession> */
class WorkSessionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'driver_id' => Driver::factory(),
            'service_date' => now('Asia/Jakarta')->toDateString(),
            'timezone' => 'Asia/Jakarta',
            'status' => 'pending_departure',
            'review_status' => 'unreviewed',
            'created_by_user_id' => fn (array $attributes): int => Driver::findOrFail($attributes['driver_id'])->user_id,
            'formula_version' => 'v5',
            'calculated_start_at' => null,
            'calculated_end_at' => null,
            'calculated_duration_minutes' => null,
            'calculated_at' => null,
            'recognized_start_at' => null,
            'recognized_end_at' => null,
            'recognized_duration_minutes' => null,
            'lock_version' => 0,
        ];
    }
}
