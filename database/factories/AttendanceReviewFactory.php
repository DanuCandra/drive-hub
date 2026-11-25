<?php

namespace Database\Factories;

use App\Models\AttendanceReview;
use App\Models\User;
use App\Models\WorkSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AttendanceReview> */
class AttendanceReviewFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'work_session_id' => WorkSession::factory(),
            'reviewed_by_user_id' => User::factory()->ga(),
            'action' => 'commented',
            'previous_status' => 'unreviewed',
            'new_status' => 'unreviewed',
            'reason' => 'Perlu pemeriksaan bukti konfirmasi.',
            'reviewed_at' => now()->toImmutable(),
        ];
    }
}
