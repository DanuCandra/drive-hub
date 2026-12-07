<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SecurityClockOutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'security';
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $rules = [
            'assignment_id' => ['required', 'integer', 'min:1'],
            'location_id' => ['required', 'integer', 'min:1'],
            'idempotency_key' => ['required', 'uuid'],
        ];
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $field) {
            $rules[$field] = ['prohibited'];
        }

        return $rules;
    }
}
