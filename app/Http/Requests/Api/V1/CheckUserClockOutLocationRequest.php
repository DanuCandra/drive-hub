<?php

namespace App\Http\Requests\Api\V1;

class CheckUserClockOutLocationRequest extends AttendanceGpsRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'user';
    }

    /** @return array<string, list<string>> */
    protected function attendanceRules(): array
    {
        return [];
    }
}
