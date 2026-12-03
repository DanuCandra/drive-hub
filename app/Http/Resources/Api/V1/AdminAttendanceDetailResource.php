<?php

namespace App\Http\Resources\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminAttendanceDetailResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $session = $this->resource['session'];
        $attendance = $this->resource['attendance_events']->keyBy('event_type');
        $services = $this->resource['services']->keyBy('id');
        $serviceEvents = $this->resource['service_events']->groupBy('work_session_service_id');
        $clockIn = $attendance->get('clock_in');
        $clockOut = $attendance->get('clock_out');
        $actualMinutes = $clockIn && $clockOut
            ? CarbonImmutable::parse($clockIn->recorded_at, 'UTC')->diffInMinutes(CarbonImmutable::parse($clockOut->recorded_at, 'UTC'), false)
            : null;
        $timeline = $attendance->values()->map(fn (object $event): array => $this->event($event, null));
        foreach ($this->resource['service_events'] as $event) {
            $timeline->push($this->event($event, $services->get($event->work_session_service_id)));
        }
        $timeline = $timeline->sort(fn (array $left, array $right): int => [$left['recorded_at'], $left['sequence'], $left['id']] <=> [$right['recorded_at'], $right['sequence'], $right['id']])->values();

        return [
            'id' => (string) $session->id, 'service_date' => substr($session->service_date, 0, 10), 'status' => $session->status,
            'driver' => ['id' => (string) $session->driver_id, 'name' => $session->driver_name, 'nik' => $session->driver_nik],
            'times' => [
                'actual' => ['start_at' => $this->timestamp($clockIn?->recorded_at), 'end_at' => $this->timestamp($clockOut?->recorded_at), 'duration_minutes' => $actualMinutes !== null && $actualMinutes >= 0 ? (int) floor($actualMinutes) : null],
                'calculated' => $this->times($session->calculated_start_at, $session->calculated_end_at, $session->calculated_duration_minutes),
                'recognized' => $this->times($session->recognized_start_at, $session->recognized_end_at, $session->recognized_duration_minutes),
            ],
            'return_comparison' => $this->resource['return_comparison'],
            'early_request' => $this->resource['early_request'],
            'reviews' => AdminAttendanceReviewResource::collection($this->resource['reviews'])->resolve($request),
            ...array_intersect_key($this->resource, array_flip(['review_actions', 'boarding_exception_actions', 'early_actions', 'correction_actions'])),
            'timeline' => $timeline->all(),
            'services' => $services->values()->map(function (object $service) use ($serviceEvents): array {
                $snapshot = $this->snapshot($service->selection_snapshot);
                $events = $serviceEvents->get($service->id, collect())->keyBy('event_type');

                return [
                    'id' => (string) $service->id, 'phase' => $service->phase, 'origin_type' => $service->origin_type,
                    'user' => ['name' => $snapshot['user_name'] ?? $service->user_name, ...(($this->resource['include_gps'] ?? true) ? ['nik' => $snapshot['user_nik'] ?? $service->user_nik] : [])],
                    'vehicle' => ['plate_number' => $snapshot['plate_number'] ?? $service->plate_number, 'brand' => $snapshot['brand'] ?? $service->brand, 'model' => $snapshot['model'] ?? $service->model],
                    'mess_name' => $snapshot['mess_name'] ?? null,
                    'pickup_at' => $this->timestamp($service->expected_pickup_at),
                    'planned_departure_at' => $snapshot['expected_departure_at'] ?? null,
                    'drive_in_at' => $this->timestamp($events->get('drive_in')?->recorded_at),
                    'boarded_at' => $this->timestamp($events->get('user_boarded')?->recorded_at),
                    'boarding_exception' => $service->boarding_exception_id === null ? null : [
                        'id' => (string) $service->boarding_exception_id,
                        'approved_at' => $this->timestamp($service->approved_at),
                        'approved_by' => $service->approved_by,
                        'reason' => $service->approval_reason,
                    ],
                    'dropped_off_at' => $this->timestamp($events->get('user_dropped_off')?->recorded_at),
                ];
            })->all(),
            'notes' => $this->resource['notes']->map(fn (object $note): array => [
                'id' => (string) $note->id, 'phase' => $note->phase, 'body' => $note->body,
                'author' => $note->author_name, 'created_at' => $this->timestamp($note->created_at),
            ])->all(),
            'revisions' => $this->resource['revisions']->map(fn (object $revision): array => [
                'id' => (string) $revision->id, 'number' => (int) $revision->revision_number,
                'author' => $revision->author_name, 'revised_at' => $this->timestamp($revision->revised_at), 'notes' => $revision->notes,
                'before' => $this->times($revision->before_start_at, $revision->before_end_at, $revision->before_duration_minutes),
                'after' => $this->times($revision->after_start_at, $revision->after_end_at, $revision->after_duration_minutes),
            ])->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function event(object $event, ?object $service): array
    {
        $isAttendance = property_exists($event, 'work_session_id');
        $phase = $service?->phase;
        $sequence = match ($event->event_type) {
            'clock_in' => 0, 'drive_in' => $phase === 'return' ? 3 : 1,
            'user_boarded' => 2, 'user_dropped_off' => 4, 'clock_out' => 5,
        };
        $snapshot = $isAttendance ? $this->snapshot($event->location_snapshot) : [];

        return [
            'id' => ($isAttendance ? 'attendance-' : 'service-').$event->id,
            'sequence' => $sequence, 'type' => $event->event_type, 'phase' => $phase,
            'actor' => ['id' => (string) $event->recorded_by_user_id, 'name' => $event->actor_name],
            'recorded_at' => $this->timestamp($event->recorded_at), 'received_at' => $this->timestamp($event->received_at),
            'recorded_offline' => (bool) $event->recorded_offline,
            'location_name' => $snapshot['location']['name'] ?? $snapshot['name'] ?? null,
            'location_status' => $snapshot['status'] ?? ($isAttendance && $event->location_id !== null ? 'inside' : null),
            ...(($this->resource['include_gps'] ?? true) ? [
                'gps' => $event->latitude !== null && $event->longitude !== null ? [
                    'latitude' => (float) $event->latitude, 'longitude' => (float) $event->longitude,
                    'accuracy_meters' => $event->accuracy_meters === null ? null : (float) $event->accuracy_meters,
                    'captured_at' => $this->timestamp($event->location_captured_at),
                ] : null,
            ] : []),
        ];
    }

    /** @return array{start_at: ?string, end_at: ?string, duration_minutes: ?int} */
    private function times(?string $start, ?string $end, int|string|null $minutes): array
    {
        return ['start_at' => $this->timestamp($start), 'end_at' => $this->timestamp($end), 'duration_minutes' => $minutes === null ? null : (int) $minutes];
    }

    /** @return array<string, mixed> */
    private function snapshot(?string $value): array
    {
        $snapshot = $value === null ? [] : json_decode($value, true, flags: JSON_THROW_ON_ERROR);

        return is_array($snapshot) ? $snapshot : [];
    }

    private function timestamp(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toISOString();
    }
}
