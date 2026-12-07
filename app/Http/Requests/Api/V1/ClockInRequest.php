<?php

namespace App\Http\Requests\Api\V1;

class ClockInRequest extends AttendanceGpsRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'driver';
    }

    /** @return array<string, list<string>> */
    protected function attendanceRules(): array
    {
        return $this->routeIs('api.v1.portal.clock-in.store') ? ['idempotency_key' => ['required', 'uuid']] : [];
    }
}
