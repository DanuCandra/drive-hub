<?php

namespace App\Models;

use Database\Factories\WorkSessionFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['driver_id', 'service_date', 'recognized_start_at', 'recognized_end_at', 'recognized_duration_minutes', 'lock_version'])]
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
            'recognized_start_at' => UtcDateTimeCast::class,
            'recognized_end_at' => UtcDateTimeCast::class,
            'recognized_duration_minutes' => 'integer',
            'lock_version' => 'integer',
            'driver_id' => 'integer',
            'created_at' => UtcDateTimeCast::class,
            'updated_at' => UtcDateTimeCast::class,
        ];
    }

    protected function serviceDate(): Attribute
    {
        return Attribute::set(fn (string|DateTimeInterface $date): string => $this->asDateTime($date)->toDateString());
    }

    /** @return BelongsTo<Driver, $this> */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'driver_id');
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
