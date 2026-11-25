<?php

namespace App\Models;

use Database\Factories\ServiceStandardFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['passenger_id', 'origin_type', 'version', 'pickup_time', 'timezone', 'outbound_minutes', 'return_minutes', 'is_active', 'created_by_user_id'])]
class ServiceStandard extends Model
{
    /** @use HasFactory<ServiceStandardFactory> */
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'outbound_minutes' => 'integer',
            'return_minutes' => 'integer',

            'is_active' => 'boolean',
            'passenger_id' => 'integer',

            'created_by_user_id' => 'integer',
            'created_at' => UtcDateTimeCast::class,
            'updated_at' => UtcDateTimeCast::class,
        ];
    }

    /** @return BelongsTo<Passenger, $this> */
    public function passenger(): BelongsTo
    {
        return $this->belongsTo(Passenger::class, 'passenger_id');
    }

    /** @return BelongsTo<User, $this> */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /** @return HasMany<WorkSessionService, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(WorkSessionService::class, 'service_standard_id');
    }
}
