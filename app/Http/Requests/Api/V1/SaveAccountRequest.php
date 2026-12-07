<?php

namespace App\Http\Requests\Api\V1;

use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('master.accounts.'.($this->isMethod('POST') ? 'create' : 'edit')) ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['nik', 'name'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
    }

    public function rules(): array
    {
        $rules = [
            'nik' => ['required', 'string', 'max:50', Rule::unique('users', 'nik')->ignore($this->route('account'))],
            'name' => ['required', 'string', 'max:255'], 'role' => ['required', Rule::in($this->user()->role === 'it' ? User::ROLES : User::ROLES_MANAGED_BY_GA)],
            'is_active' => ['required', 'boolean'],
            'password' => ['bail', $this->isMethod('POST') ? 'required' : 'nullable', 'string', 'min:8', 'max:72', function (string $attribute, string $value, Closure $fail): void {
                if (strlen($value) > 72) {
                    $fail('Kata sandi maksimal 72 byte.');
                }
                if (str_contains($value, "\0")) {
                    $fail('Kata sandi mengandung karakter yang tidak didukung.');
                }
            }],
            'revision' => [$this->isMethod('POST') ? 'prohibited' : 'required', 'string', 'size:64'],
        ];
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $key) {
            $rules[$key] = ['prohibited'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['required' => ':attribute wajib diisi.', 'string' => ':attribute harus berupa teks.', 'unique' => ':attribute sudah digunakan.', 'min.string' => ':attribute minimal :min karakter.', 'max.string' => ':attribute maksimal :max karakter.', 'in' => ':attribute tidak sesuai.', 'prohibited' => ':attribute tidak dapat diubah melalui formulir ini.'];
    }

    public function attributes(): array
    {
        return ['nik' => 'NIK', 'name' => 'Nama', 'role' => 'Role', 'password' => 'Kata sandi', 'is_active' => 'Status aktif', 'revision' => 'Versi data'];
    }
}
