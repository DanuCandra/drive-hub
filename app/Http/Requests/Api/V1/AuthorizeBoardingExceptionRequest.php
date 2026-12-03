<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AuthorizeBoardingExceptionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('attendance.view') && $this->user()->can('attendance.review');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $rules = [
            'revision' => ['required', 'string', 'size:64'],
            'reason' => ['required', 'string', 'max:1000'],
        ];

        return $rules + array_fill_keys(array_diff(array_keys($this->all()), array_keys($rules)), ['prohibited']);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['reason.required' => 'Isi alasan pengesahan.', 'reason.max' => 'Alasan maksimal 1000 karakter.'];
    }
}
