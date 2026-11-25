<?php

namespace App\Http\Resources\Api\V1;

use App\AttendanceEngine;
use App\Models\ServiceConfirmation;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceServiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $service = $this->resource;
        $session = $service->workSession;
        $type = $service->phase === 'departure' ? 'BOARDED' : 'DROPPED_OFF';
        $confirmation = $service->confirmations->firstWhere('confirmation_type', $type);
        $snapshot = $service->selection_snapshot ?? [];
        $actor = $request->user();
        $closed = $session->status === 'completed' || $session->review_status === 'verified';
        $returnReady = $service->phase === 'departure' || app(AttendanceEngine::class)->canStartReturn($session);

        return [
            'id' => (string) $service->getKey(),
            'work_session_id' => (string) $session->getKey(),
            'service_date' => $session->service_date->format('Y-m-d'),
            'lock_version' => $session->lock_version,
            'phase' => $service->phase,
            'passenger' => ['id' => (string) $service->passenger_id, 'name' => $snapshot['passenger_name'] ?? $service->passenger->user->name],
            'driver' => ['id' => (string) $session->driver_id, 'name' => $snapshot['driver_name'] ?? $session->driver->user->name],
            'vehicle' => ['id' => (string) $service->vehicle_id, 'plate_number' => $snapshot['plate_number'] ?? $service->vehicle->plate_number],
            'origin_type' => $service->origin_type,
            'destination_type' => $service->destination_type,
            'selected_at' => self::timestamp($service->selected_at),
            'standard' => [
                'id' => $service->service_standard_id === null ? null : (string) $service->service_standard_id,
                'version' => $service->standard_version,
                'pickup_at' => self::timestamp($service->standard_pickup_at),
                'outbound_minutes' => $service->standard_outbound_minutes,
                'return_minutes' => $service->standard_return_minutes,
            ],
            'confirmation_type' => $type,
            'confirmation' => $confirmation ? self::confirmation($confirmation) : null,
            'confirmation_state' => $confirmation ? 'confirmed' : ($closed ? 'closed' : ($returnReady ? 'pending' : 'waiting_departure')),
            'can_confirm' => $actor?->role === 'user' && $actor->is_active && $service->passenger->user_id === $actor->getKey()
                && ! $closed && $confirmation === null && $returnReady,
        ];
    }

    /** @return array<string, mixed> */
    private static function confirmation(ServiceConfirmation $confirmation): array
    {
        return [
            'id' => (string) $confirmation->getKey(),
            'type' => $confirmation->confirmation_type,
            'confirmed_at' => self::timestamp($confirmation->confirmed_at),
            'received_at' => self::timestamp($confirmation->received_at),
            'location' => [
                'status' => $confirmation->location_status,
                'latitude' => $confirmation->latitude,
                'longitude' => $confirmation->longitude,
                'accuracy_meters' => $confirmation->accuracy_meters,
                'captured_at' => self::timestamp($confirmation->location_captured_at),
            ],
        ];
    }

    public static function timestamp(?DateTimeInterface $value): ?string
    {
        return $value === null ? null : DateTimeImmutable::createFromInterface($value)->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }
}
