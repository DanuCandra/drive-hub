<?php

namespace App\Models;

use Database\Factories\ScheduleChangeRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['passenger_id', 'requested_by_user_id', 'service_date', 'timezone', 'service_standard_id', 'standard_version', 'reference_pickup_at', 'requested_pickup_at', 'reason', 'status', 'requested_at', 'cancelled_by_user_id', 'cancelled_at', 'reviewed_by_user_id', 'reviewed_at', 'review_notes'])]
class ScheduleChangeRequest extends Model
{
    /** @use HasFactory<ScheduleChangeRequestFactory> */
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'service_date' => 'immutable_date',
            'standard_version' => 'integer',
            'reference_pickup_at' => UtcDateTimeCast::class,
            'requested_pickup_at' => UtcDateTimeCast::class,
            'requested_at' => UtcDateTimeCast::class,
            'cancelled_at' => UtcDateTimeCast::class,
            'reviewed_at' => UtcDateTimeCast::class,
            'passenger_id' => 'integer',
            'requested_by_user_id' => 'integer',
            'service_standard_id' => 'integer',
            'cancelled_by_user_id' => 'integer',
            'reviewed_by_user_id' => 'integer',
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
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by_user_id');
    }

    /** @return BelongsTo<ServiceStandard, $this> */
    public function serviceStandard(): BelongsTo
    {
        return $this->belongsTo(ServiceStandard::class, 'service_standard_id');
    }

    /** @return BelongsTo<User, $this> */
    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by_user_id');
    }
}
