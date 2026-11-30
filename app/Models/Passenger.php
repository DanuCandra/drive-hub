<?php

namespace App\Models;

use Database\Factories\PassengerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['user_id', 'default_driver_id', 'default_origin_type', 'mess_location_id', 'pickup_time'])]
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
            'mess_location_id' => 'integer',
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

    /** @return BelongsTo<Location, $this> */
    public function messLocation(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'mess_location_id');
    }

    /** @return HasOne<ServiceStandard, $this> */
    public function serviceStandard(): HasOne
    {
        return $this->hasOne(ServiceStandard::class, 'passenger_id');
    }

    /** @return HasMany<WorkSessionService, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(WorkSessionService::class, 'passenger_id');
    }
}
