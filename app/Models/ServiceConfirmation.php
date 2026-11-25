<?php

namespace App\Models;

use Database\Factories\ServiceConfirmationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['work_session_service_id', 'confirmed_by_user_id', 'confirmation_type', 'idempotency_key', 'confirmed_at', 'received_at', 'latitude', 'longitude', 'accuracy_meters', 'location_status', 'location_captured_at', 'location_note', 'sync_event_id'])]
class ServiceConfirmation extends RecordedModel
{
    /** @use HasFactory<ServiceConfirmationFactory> */
    use HasFactory;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'confirmed_at' => UtcDateTimeCast::class,
            'received_at' => UtcDateTimeCast::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'accuracy_meters' => 'decimal:2',
            'location_captured_at' => UtcDateTimeCast::class,
            'work_session_service_id' => 'integer',
            'confirmed_by_user_id' => 'integer',
            'sync_event_id' => 'integer',
        ];
    }

    /** @return BelongsTo<WorkSessionService, $this> */
    public function service(): BelongsTo
    {
        return $this->belongsTo(WorkSessionService::class, 'work_session_service_id');
    }

    /** @return BelongsTo<User, $this> */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by_user_id');
    }

    /** @return BelongsTo<SyncEvent, $this> */
    public function syncEvent(): BelongsTo
    {
        return $this->belongsTo(SyncEvent::class, 'sync_event_id');
    }
}
