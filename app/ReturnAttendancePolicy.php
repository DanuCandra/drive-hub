<?php

namespace App;

use Illuminate\Support\Facades\DB;

class ReturnAttendancePolicy
{
    /** @return array{return_late_tolerance_minutes:?int} */
    public function values(?object $record = null): array
    {
        $record ??= DB::table('attendance_policies')->where('code', 'DEFAULT')->first();

        return [
            'return_late_tolerance_minutes' => $record?->return_late_tolerance_minutes === null ? null : (int) $record->return_late_tolerance_minutes,
        ];
    }

    /** @param array<string, mixed> $values */
    public function revision(array $values): string
    {
        return hash_hmac('sha256', json_encode($values, JSON_THROW_ON_ERROR), config('app.key'));
    }
}
