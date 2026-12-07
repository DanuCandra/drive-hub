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
        $clockIn = now('UTC');

        return [
            'driver_id' => Driver::factory(),
            'service_date' => $clockIn->copy()->setTimezone('Asia/Jakarta')->toDateString(),
            'recognized_start_at' => $clockIn,
            'recognized_end_at' => null,
            'recognized_duration_minutes' => null,
            'lock_version' => 0,
        ];
    }
}
