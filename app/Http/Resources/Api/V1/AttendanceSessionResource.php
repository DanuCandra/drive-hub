<?php

namespace App\Http\Resources\Api\V1;

use App\AttendanceCalculator;
use App\AttendanceEngine;
use App\Models\WorkSessionService;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AttendanceSessionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $session = $this->resource;
        $session->services->each(fn (WorkSessionService $service) => $service->setRelation('workSession', $session));
        $departure = $session->services->firstWhere('phase', 'departure');
        $return = $session->services->firstWhere('phase', 'return');

        return [
            'id' => (string) $session->getKey(),
            'driver' => ['id' => (string) $session->driver_id, 'name' => $session->driver->user->name],
            'service_date' => $session->service_date->format('Y-m-d'),
            'timezone' => $session->timezone,
            'status' => $session->status,
            'review_status' => $session->review_status,
            'formula_version' => $session->formula_version,
            'lock_version' => $session->lock_version,
            'return_available' => $session->status !== 'completed' && $session->review_status !== 'verified'
                && app(AttendanceEngine::class)->canStartReturn($session),
            'missing_confirmations' => [
                'departure' => ! $departure?->confirmations->contains('confirmation_type', 'BOARDED'),
                'return' => ! $return?->confirmations->contains('confirmation_type', 'DROPPED_OFF'),
            ],
            'calculated' => $this->times($session->calculated_start_at, $session->calculated_end_at),
            'recognized' => $this->times($session->recognized_start_at, $session->recognized_end_at),
            'services' => AttendanceServiceResource::collection($session->services),
            'notes' => $session->notes->map(fn ($note): array => [
                'id' => (string) $note->getKey(), 'author_user_id' => (string) $note->author_user_id,
                'phase' => $note->phase, 'body' => $note->body, 'created_at' => AttendanceServiceResource::timestamp($note->created_at),
            ]),
            'revisions' => $session->revisions->map(fn ($revision): array => [
                'id' => (string) $revision->getKey(), 'number' => $revision->revision_number,
                'revised_by_user_id' => (string) $revision->revised_by_user_id,
                'before' => $this->times($revision->before_start_at, $revision->before_end_at),
                'after' => $this->times($revision->after_start_at, $revision->after_end_at),
                'reason' => $revision->reason, 'evidence' => $revision->evidence,
                'revised_at' => AttendanceServiceResource::timestamp($revision->revised_at),
            ]),
            'reviews' => $session->reviews->map(fn ($review): array => [
                'id' => (string) $review->getKey(), 'reviewed_by_user_id' => (string) $review->reviewed_by_user_id,
                'action' => $review->action, 'previous_status' => $review->previous_status,
                'new_status' => $review->new_status, 'reason' => $review->reason,
                'reviewed_at' => AttendanceServiceResource::timestamp($review->reviewed_at),
            ]),
        ];
    }

    /** @return array{start_at: ?string, end_at: ?string, duration_seconds: ?float, duration_minutes: ?int} */
    private function times(?DateTimeImmutable $start, ?DateTimeImmutable $end): array
    {
        $calculation = app(AttendanceCalculator::class)->calculate('MESS', $start, null, 'MESS', $end, null);

        return [
            'start_at' => AttendanceServiceResource::timestamp($start),
            'end_at' => AttendanceServiceResource::timestamp($end),
            'duration_seconds' => $calculation['duration_seconds'],
            'duration_minutes' => $calculation['duration_minutes'],
        ];
    }
}
