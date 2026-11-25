<?php

namespace Database\Factories;

use App\Models\ServiceConfirmation;
use App\Models\WorkSessionService;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<ServiceConfirmation> */
class ServiceConfirmationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'work_session_service_id' => WorkSessionService::factory(),
            'confirmed_by_user_id' => fn (array $attributes): int => WorkSessionService::findOrFail($attributes['work_session_service_id'])->passenger->user_id,
            'confirmation_type' => fn (array $attributes): string => WorkSessionService::findOrFail($attributes['work_session_service_id'])->phase === 'return' ? 'DROPPED_OFF' : 'BOARDED',
            'idempotency_key' => (string) Str::uuid(),
            'confirmed_at' => now()->toImmutable(),
            'received_at' => now()->toImmutable(),
            'latitude' => null,
            'longitude' => null,
            'accuracy_meters' => null,
            'location_status' => 'unavailable',
            'location_captured_at' => null,
            'location_note' => null,
        ];
    }
}
