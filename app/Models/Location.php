<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\LocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['code', 'name', 'type', 'latitude', 'longitude', 'radius_meters', 'clock_in_time', 'clock_in_window_minutes', 'return_late_tolerance_minutes', 'timezone', 'created_by_user_id'])]
class Location extends Model
{
    /** @use HasFactory<LocationFactory> */
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $attributes = ['clock_in_window_minutes' => 15, 'return_late_tolerance_minutes' => null];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'radius_meters' => 'integer',
            'clock_in_window_minutes' => 'integer',
            'return_late_tolerance_minutes' => 'integer',
            'created_by_user_id' => 'integer',
            'created_at' => UtcDateTimeCast::class,
            'updated_at' => UtcDateTimeCast::class,
        ];
    }

    /** @return array{standard: CarbonImmutable, opens: CarbonImmutable} */
    public function clockInSchedule(CarbonImmutable $at): array
    {
        $date = $at->setTimezone($this->timezone)->toDateString();
        $standard = CarbonImmutable::parse($date.' '.$this->clock_in_time, $this->timezone)->utc();

        return ['standard' => $standard, 'opens' => $standard->subMinutes($this->clock_in_window_minutes)];
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return HasMany<Passenger, $this> */
    public function passengers(): HasMany
    {
        return $this->hasMany(Passenger::class, 'mess_location_id');
    }
}
