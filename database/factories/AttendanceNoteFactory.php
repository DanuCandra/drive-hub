<?php

namespace Database\Factories;

use App\Models\AttendanceNote;
use App\Models\WorkSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AttendanceNote> */
class AttendanceNoteFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'work_session_id' => WorkSession::factory(),
            'author_user_id' => fn (array $attributes): int => WorkSession::findOrFail($attributes['work_session_id'])->driver->user_id,
            'phase' => 'departure',
            'body' => 'Menunggu User sebelum berangkat.',
            'created_at' => now()->toImmutable(),
        ];
    }
}
