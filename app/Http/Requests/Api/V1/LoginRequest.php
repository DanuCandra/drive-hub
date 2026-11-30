<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('nik'))) {
            $this->merge(['nik' => trim($this->input('nik'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['nik' => ['required', 'string', 'max:50'], 'password' => ['required', 'string', 'max:1024']];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['nik.required' => 'Isi NIK.', 'nik.string' => 'NIK harus berupa teks.', 'nik.max' => 'NIK maksimal 50 karakter.', 'password.required' => 'Isi kata sandi.'];
    }
}
