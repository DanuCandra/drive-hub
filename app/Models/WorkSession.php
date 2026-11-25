<?php

namespace App\Models;

use Database\Factories\WorkSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['driver_id', 'service_date', 'timezone', 'status', 'review_status', 'created_by_user_id', 'formula_version', 'calculated_start_at', 'calculated_end_at', 'calculated_duration_minutes', 'calculated_at', 'recognized_start_at', 'recognized_end_at', 'recognized_duration_minutes', 'lock_version'])]
class WorkSession extends Model
{
    /** @use HasFactory<WorkSessionFactory> */
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'service_date' => 'immutable_date',
            'calculated_start_at' => UtcDateTimeCast::class,
            'calculated_end_at' => UtcDateTimeCast::class,
            'calculated_duration_minutes' => 'integer',
            'calculated_at' => UtcDateTimeCast::class,
            'recognized_start_at' => UtcDateTimeCast::class,
            'recognized_end_at' => UtcDateTimeCast::class,
            'recognized_duration_minutes' => 'integer',
            'lock_version' => 'integer',
            'driver_id' => 'integer',
            'created_by_user_id' => 'integer',
            'created_at' => UtcDateTimeCast::class,
            'updated_at' => UtcDateTimeCast::class,
        ];
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return HasMany<WorkSessionService, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(WorkSessionService::class, 'work_session_id');
    }

    /** @return HasMany<AttendanceNote, $this> */
    public function notes(): HasMany
    {
        return $this->hasMany(AttendanceNote::class, 'work_session_id');
    }

    /** @return HasMany<AttendanceRevision, $this> */
    public function revisions(): HasMany
    {
        return $this->hasMany(AttendanceRevision::class, 'work_session_id');
    }

    /** @return HasMany<AttendanceReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(AttendanceReview::class, 'work_session_id');
    }

    /** @return HasMany<SyncEvent, $this> */
    public function syncEvents(): HasMany
    {
        return $this->hasMany(SyncEvent::class, 'work_session_id');
    }
}
