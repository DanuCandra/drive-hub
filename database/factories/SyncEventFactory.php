<?php

namespace Database\Factories;

use App\Models\SyncEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<SyncEvent>
 */
class SyncEventFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $payload = ['location' => ['status' => 'unavailable']];

        return [
            'actor_user_id' => User::factory()->state(['role' => 'user', 'is_active' => true]),
            'client_event_id' => (string) Str::uuid(),
            'device_id' => (string) Str::uuid(),
            'event_type' => 'service.user_boarded',
            'client_session_id' => (string) Str::uuid(),
            'base_version' => null,
            'work_session_id' => null,
            'depends_on_event_id' => null,
            'client_recorded_at' => now()->toImmutable(),
            'received_at' => now()->toImmutable(),
            'processed_at' => null,
            'recorded_offline' => false,
            'status' => 'received',
            'payload' => $payload,
            'payload_hash' => fn (array $attributes): string => hash('sha256', json_encode($attributes['payload'], JSON_THROW_ON_ERROR)),
            'rejection_code' => null,
        ];
    }

    public function offline(): static
    {
        return $this->state(fn (array $attributes): array => ['recorded_offline' => true]);
    }
}
