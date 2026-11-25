<?php

namespace App\Models;

use Database\Factories\PassengerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'default_driver_id', 'default_origin_type'])]
class Passenger extends Model
{
    /** @use HasFactory<PassengerFactory> */
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'default_driver_id' => 'integer',

            'created_at' => UtcDateTimeCast::class,
            'updated_at' => UtcDateTimeCast::class,
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<Driver, $this> */
    public function defaultDriver(): BelongsTo
    {
        return $this->belongsTo(Driver::class, 'default_driver_id');
    }

    /** @return HasMany<Driver, $this> */
    public function defaultForDrivers(): HasMany
    {
        return $this->hasMany(Driver::class, 'default_passenger_id');
    }

    /** @return HasMany<ServiceStandard, $this> */
    public function serviceStandards(): HasMany
    {
        return $this->hasMany(ServiceStandard::class, 'passenger_id');
    }

    /** @return HasMany<WorkSessionService, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(WorkSessionService::class, 'passenger_id');
    }

    /** @return HasMany<ScheduleChangeRequest, $this> */
    public function scheduleChangeRequests(): HasMany
    {
        return $this->hasMany(ScheduleChangeRequest::class, 'passenger_id');
    }
}
