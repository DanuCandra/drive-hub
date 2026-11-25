<?php

namespace Database\Factories;

use App\Models\AttendanceRevision;
use App\Models\User;
use App\Models\WorkSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AttendanceRevision> */
class AttendanceRevisionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'work_session_id' => WorkSession::factory(),
            'revised_by_user_id' => User::factory()->ga(),
            'revision_number' => 1,
            'before_start_at' => null,
            'before_end_at' => null,
            'before_duration_minutes' => null,
            'after_start_at' => now()->toImmutable(),
            'after_end_at' => null,
            'after_duration_minutes' => null,
            'reason' => 'Waktu masuk ditetapkan berdasarkan pemeriksaan GA.',
            'evidence' => ['source' => 'driver_chronology'],
            'revised_at' => now()->toImmutable(),
        ];
    }
}
