<?php

namespace Database\Factories;

use App\Models\Passenger;
use App\Models\ScheduleChangeRequest;
use App\Models\ServiceStandard;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ScheduleChangeRequest> */
class ScheduleChangeRequestFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'passenger_id' => Passenger::factory(),
            'requested_by_user_id' => fn (array $attributes): int => Passenger::findOrFail($attributes['passenger_id'])->user_id,
            'service_date' => now('Asia/Jakarta')->addDay()->toDateString(),
            'timezone' => 'Asia/Jakarta',
            'service_standard_id' => fn (array $attributes): int => ServiceStandard::factory()->for(Passenger::findOrFail($attributes['passenger_id']))->create()->getKey(),
            'standard_version' => fn (array $attributes): int => ServiceStandard::findOrFail($attributes['service_standard_id'])->version,
            'reference_pickup_at' => fn (array $attributes): CarbonImmutable => CarbonImmutable::parse($attributes['service_date'].' 06:00:00', 'Asia/Jakarta')->utc(),
            'requested_pickup_at' => fn (array $attributes): CarbonImmutable => CarbonImmutable::parse($attributes['service_date'].' 05:30:00', 'Asia/Jakarta')->utc(),
            'reason' => 'Ada kegiatan lebih awal.',
            'status' => 'pending',
            'requested_at' => now()->toImmutable(),
            'cancelled_by_user_id' => null,
            'cancelled_at' => null,
            'reviewed_by_user_id' => null,
            'reviewed_at' => null,
            'review_notes' => null,
        ];
    }
}
