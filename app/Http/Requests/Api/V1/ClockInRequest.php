<?php

namespace App\Http\Requests\Api\V1;

class ClockInRequest extends CheckLocationRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return array_replace(parent::rules(), ['idempotency_key' => ['required', 'uuid']]);
    }
}
