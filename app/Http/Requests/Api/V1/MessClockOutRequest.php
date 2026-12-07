<?php

namespace App\Http\Requests\Api\V1;

class MessClockOutRequest extends AttendanceGpsRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'user';
    }

    /** @return array<string, list<string>> */
    protected function attendanceRules(): array
    {
        return [
            'assignment_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'uuid'],
        ];
    }
}
