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
            'before_start_at' => now('UTC')->toImmutable()->subMinute(),
            'before_end_at' => null,
            'after_start_at' => now('UTC')->toImmutable()->subMinutes(2),
            'after_end_at' => null,
            'reason' => 'Waktu masuk ditetapkan berdasarkan pemeriksaan GA.',
            'revised_at' => now('UTC')->toImmutable(),
        ];
    }
}
