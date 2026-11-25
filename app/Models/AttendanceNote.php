<?php

namespace App\Models;

use Database\Factories\AttendanceNoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['work_session_id', 'author_user_id', 'phase', 'body', 'created_at'])]
class AttendanceNote extends RecordedModel
{
    /** @use HasFactory<AttendanceNoteFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_at' => UtcDateTimeCast::class,
            'work_session_id' => 'integer',
            'author_user_id' => 'integer',
        ];
    }

    /** @return BelongsTo<WorkSession, $this> */
    public function workSession(): BelongsTo
    {
        return $this->belongsTo(WorkSession::class, 'work_session_id');
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }
}
