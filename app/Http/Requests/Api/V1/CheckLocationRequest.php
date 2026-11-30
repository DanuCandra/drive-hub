<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class CheckLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'driver';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_meters' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'captured_at' => ['required', 'date_format:Y-m-d\TH:i:s.v\Z'],
        ];
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $field) {
            $rules[$field] = ['prohibited'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['required' => 'Data GPS belum lengkap.', 'numeric' => 'Data GPS tidak valid.', 'between' => 'Koordinat GPS tidak valid.', 'min' => 'Akurasi GPS tidak valid.', 'date_format' => 'Waktu GPS tidak valid.', 'prohibited' => 'Data ini tidak dapat ditentukan pada pemeriksaan GPS.'];
    }
}
