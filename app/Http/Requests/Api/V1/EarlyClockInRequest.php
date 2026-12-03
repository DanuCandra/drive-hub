<?php

namespace App\Http\Requests\Api\V1;

class EarlyClockInRequest extends ClockInRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return array_replace(parent::rules(), ['driver_note' => ['nullable', 'string', 'max:1000']]);
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['driver_note' => 'catatan'];
    }
}
