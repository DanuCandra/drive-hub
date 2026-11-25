<?php

namespace App\Models;

use Database\Factories\WorkSessionServiceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['work_session_id', 'phase', 'passenger_id', 'vehicle_id', 'origin_type', 'destination_type', 'selected_by_user_id', 'selected_at', 'service_standard_id', 'standard_version', 'standard_pickup_at', 'standard_outbound_minutes', 'standard_return_minutes', 'selection_snapshot'])]
class WorkSessionService extends Model
{
    /** @use HasFactory<WorkSessionServiceFactory> */
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'selected_at' => UtcDateTimeCast::class,
            'standard_version' => 'integer',
            'standard_pickup_at' => UtcDateTimeCast::class,
            'standard_outbound_minutes' => 'integer',
            'standard_return_minutes' => 'integer',
            'selection_snapshot' => 'array',
            'work_session_id' => 'integer',
            'passenger_id' => 'integer',
            'vehicle_id' => 'integer',

            'selected_by_user_id' => 'integer',
            'service_standard_id' => 'integer',
            'created_at' => UtcDateTimeCast::class,
            'updated_at' => UtcDateTimeCast::class,
        ];
    }

    /** @return BelongsTo<WorkSession, $this> */
    public function workSession(): BelongsTo
    {
        return $this->belongsTo(WorkSession::class, 'work_session_id');
    }

    /** @return BelongsTo<Passenger, $this> */
    public function passenger(): BelongsTo
    {
        return $this->belongsTo(Passenger::class, 'passenger_id');
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    /** @return BelongsTo<User, $this> */
    public function selectedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'selected_by_user_id');
    }

    /** @return BelongsTo<ServiceStandard, $this> */
    public function serviceStandard(): BelongsTo
    {
        return $this->belongsTo(ServiceStandard::class, 'service_standard_id');
    }

    /** @return HasMany<ServiceConfirmation, $this> */
    public function confirmations(): HasMany
    {
        return $this->hasMany(ServiceConfirmation::class, 'work_session_service_id');
    }
}
