<?php

namespace App\Models;

use Database\Factories\AttendanceRevisionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['work_session_id', 'revised_by_user_id', 'revision_number', 'before_start_at', 'before_end_at', 'before_duration_minutes', 'after_start_at', 'after_end_at', 'after_duration_minutes', 'reason', 'evidence', 'revised_at'])]
class AttendanceRevision extends RecordedModel
{
    /** @use HasFactory<AttendanceRevisionFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'revision_number' => 'integer',
            'before_start_at' => UtcDateTimeCast::class,
            'before_end_at' => UtcDateTimeCast::class,
            'before_duration_minutes' => 'integer',
            'after_start_at' => UtcDateTimeCast::class,
            'after_end_at' => UtcDateTimeCast::class,
            'after_duration_minutes' => 'integer',
            'evidence' => 'array',
            'revised_at' => UtcDateTimeCast::class,
            'work_session_id' => 'integer',
            'revised_by_user_id' => 'integer',
        ];
    }

    /** @return BelongsTo<WorkSession, $this> */
    public function workSession(): BelongsTo
    {
        return $this->belongsTo(WorkSession::class, 'work_session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function revisedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revised_by_user_id');
    }
}
