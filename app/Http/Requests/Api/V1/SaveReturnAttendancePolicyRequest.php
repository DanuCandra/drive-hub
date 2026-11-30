<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SaveReturnAttendancePolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.view') && $this->user()->can('settings.edit');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'return_early_tolerance_minutes' => ['prohibited'],
            'return_late_tolerance_minutes' => ['present', 'nullable', 'integer', 'min:0', 'max:2147483647'],
            'revision' => ['required', 'string', 'size:64'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['return_late_tolerance_minutes' => 'batas lebih lama'];
    }
}
