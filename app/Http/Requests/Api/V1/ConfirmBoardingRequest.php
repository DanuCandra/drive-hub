<?php

namespace App\Http\Requests\Api\V1;

class ConfirmBoardingRequest extends ClockInRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'user';
    }
}
