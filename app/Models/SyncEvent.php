<?php

namespace App\Models;

use Database\Factories\SyncEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['client_event_id', 'device_id', 'event_type', 'client_session_id', 'base_version', 'depends_on_event_id', 'client_recorded_at', 'recorded_offline', 'payload'])]
#[Hidden(['payload', 'payload_hash'])]
class SyncEvent extends Model
{
    /** @use HasFactory<SyncEventFactory> */
    use HasFactory;

    public const array STATUSES = ['received', 'pending_dependency', 'applied', 'needs_review', 'rejected'];

    public const array EVENT_TYPES = [
        'service.departure_selected',
        'service.return_selected',
        'service.note_added',
        'service.user_boarded',
        'service.user_dropped_off',
    ];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'actor_user_id' => 'integer',
            'work_session_id' => 'integer',
            'base_version' => 'integer',
            'client_recorded_at' => UtcDateTimeCast::class,
            'received_at' => UtcDateTimeCast::class,
            'processed_at' => UtcDateTimeCast::class,
            'recorded_offline' => 'boolean',
            'payload' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }

    /** @return BelongsTo<WorkSession, $this> */
    public function workSession(): BelongsTo
    {
        return $this->belongsTo(WorkSession::class);
    }

    /** @return HasOne<ServiceConfirmation, $this> */
    public function confirmation(): HasOne
    {
        return $this->hasOne(ServiceConfirmation::class);
    }
}
