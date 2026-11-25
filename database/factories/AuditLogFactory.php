<?php

namespace Database\Factories;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AuditLog> */
class AuditLogFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'actor_user_id' => User::factory()->ga(),
            'actor_role' => 'ga',
            'action' => 'attendance.reviewed',
            'subject_type' => null,
            'subject_id' => null,
            'before_values' => null,
            'after_values' => ['review_status' => 'unreviewed'],
            'reason' => 'Pemeriksaan operasional.',
            'ip_address' => null,
            'user_agent' => null,
            'occurred_at' => now()->toImmutable(),
        ];
    }
}
