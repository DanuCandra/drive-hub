<?php

namespace App\Http\Requests\Api\V1;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && strlen($value) > 72) {
                        $fail('Kata sandi maksimal 72 byte.');
                    }
                }],
            'password_confirmation' => ['required', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'current_password.required' => 'Isi kata sandi saat ini.',
            'current_password.current_password' => 'Kata sandi saat ini belum sesuai.',
            'password.required' => 'Isi kata sandi baru.',
            'password_confirmation.required' => 'Ulangi kata sandi baru.',
            'password.confirmed' => 'Konfirmasi kata sandi belum sesuai.',
            'password.different' => 'Gunakan kata sandi yang berbeda.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
        ];
    }
}
