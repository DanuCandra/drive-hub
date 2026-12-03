<?php

namespace App;

use Carbon\CarbonImmutable;

class EarlyAttendance
{
    public function revision(object $session, object $submission): string
    {
        return hash_hmac('sha256', json_encode([
            'session' => (string) $session->id, 'lock_version' => (int) $session->lock_version,
            'start_at' => $session->recognized_start_at, 'end_at' => $session->recognized_end_at,
            'submission' => (string) $submission->id, 'status' => $submission->status,
            'requested_start_at' => $submission->requested_start_at,
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }

    /** @return array<string, mixed>|null */
    public function projection(?object $submission): ?array
    {
        if (! $submission) {
            return null;
        }

        return ['id' => (string) $submission->id, 'status' => $submission->status,
            'requested_start_at' => $this->timestamp($submission->requested_start_at), 'driver_note' => $submission->driver_note,
            'requested_at' => $this->timestamp($submission->requested_at),
            'reviewed_at' => $this->timestamp($submission->reviewed_at), 'reviewed_by' => $submission->reviewer_name ?? null,
            'approved_start_at' => $this->timestamp($submission->approved_start_at), 'review_notes' => $submission->review_notes];
    }

    private function timestamp(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toISOString();
    }
}
