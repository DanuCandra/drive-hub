<?php

namespace App\Models;

use Database\Factories\AttendanceReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['work_session_id', 'reviewed_by_user_id', 'action', 'previous_status', 'new_status', 'notes', 'comparison_snapshot', 'reviewed_at'])]
class AttendanceReview extends RecordedModel
{
    /** @use HasFactory<AttendanceReviewFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'comparison_snapshot' => 'array',
            'reviewed_at' => UtcDateTimeCast::class,
            'work_session_id' => 'integer',
            'reviewed_by_user_id' => 'integer',
        ];
    }

    /** @return BelongsTo<WorkSession, $this> */
    public function workSession(): BelongsTo
    {
        return $this->belongsTo(WorkSession::class, 'work_session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
