<?php

namespace App;

use Carbon\CarbonImmutable;

class AttendanceCorrection
{
    public function revision(object $session, int $number): string
    {
        return hash_hmac('sha256', json_encode([
            'id' => (string) $session->id, 'status' => $session->status,
            'lock_version' => (int) $session->lock_version, 'revision_number' => $number,
            'recognized' => $this->times($session),
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }

    /** @return array{start_at:?string,end_at:?string,duration_minutes:?int} */
    public function times(object $session): array
    {
        return [
            'start_at' => $session->recognized_start_at === null ? null : CarbonImmutable::parse($session->recognized_start_at, 'UTC')->toISOString(),
            'end_at' => $session->recognized_end_at === null ? null : CarbonImmutable::parse($session->recognized_end_at, 'UTC')->toISOString(),
            'duration_minutes' => $session->recognized_duration_minutes === null ? null : (int) $session->recognized_duration_minutes,
        ];
    }
}
