<?php

namespace Database\Factories;

use App\Models\Passenger;
use App\Models\ServiceStandard;
use App\Models\Vehicle;
use App\Models\WorkSession;
use App\Models\WorkSessionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<WorkSessionService> */
class WorkSessionServiceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'work_session_id' => WorkSession::factory(),
            'phase' => 'departure',
            'passenger_id' => Passenger::factory(),
            'vehicle_id' => fn (array $attributes): int => WorkSession::findOrFail($attributes['work_session_id'])->driver->default_vehicle_id,
            'service_standard_id' => fn (array $attributes): int => ServiceStandard::factory()->for(Passenger::findOrFail($attributes['passenger_id']))->create()->getKey(),
            'origin_type' => 'AST',
            'destination_type' => null,

            'selected_by_user_id' => fn (array $attributes): int => WorkSession::findOrFail($attributes['work_session_id'])->driver->user_id,
            'selected_at' => now()->toImmutable(),
            'standard_version' => fn (array $attributes): int => ServiceStandard::findOrFail($attributes['service_standard_id'])->version,
            'standard_pickup_at' => fn (array $attributes): CarbonImmutable => CarbonImmutable::parse(WorkSession::findOrFail($attributes['work_session_id'])->service_date->toDateString().' '.ServiceStandard::findOrFail($attributes['service_standard_id'])->pickup_time, 'Asia/Jakarta')->utc(),
            'standard_outbound_minutes' => fn (array $attributes): ?int => ServiceStandard::findOrFail($attributes['service_standard_id'])->outbound_minutes,
            'standard_return_minutes' => fn (array $attributes): ?int => ServiceStandard::findOrFail($attributes['service_standard_id'])->return_minutes,
            'selection_snapshot' => fn (array $attributes): array => [
                'passenger_name' => Passenger::findOrFail($attributes['passenger_id'])->user->name,
                'plate_number' => Vehicle::findOrFail($attributes['vehicle_id'])->plate_number,
            ],
        ];
    }

    public function returning(string $destination = 'AST'): static
    {
        return $this->state(fn (array $attributes): array => [
            'phase' => 'return',
            'origin_type' => null,
            'destination_type' => $destination,
        ]);
    }
}
