<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreDriverNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'driver';
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('body'))) {
            $this->merge(['body' => preg_replace('/^\s+|\s+$/u', '', str_replace(["\r\n", "\r"], "\n", $this->input('body')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = ['phase' => ['required', 'in:departure,return'], 'body' => ['required', 'string', 'max:2000'], 'idempotency_key' => ['required', 'uuid']];
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $field) {
            $rules[$field] = ['prohibited'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['body.required' => 'Tulis catatan terlebih dahulu.', 'body.max' => 'Catatan maksimal 2.000 karakter.', 'body.string' => 'Catatan harus berupa teks.', 'phase.in' => 'Pilih Berangkat atau Pulang.', 'prohibited' => 'Data ini tidak dapat ditentukan saat menulis catatan.'];
    }
}
