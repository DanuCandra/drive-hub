<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePassengerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('master.passengers.'.($this->isMethod('POST') ? 'create' : 'edit')) ?? false;
    }

    public function rules(): array
    {
        $rules = [
            'user_id' => $this->isMethod('POST') ? ['required', 'integer', Rule::exists('users', 'id')->where('role', 'user'), Rule::unique('passengers', 'user_id')] : ['prohibited'],
            'default_driver_id' => ['present', 'nullable', 'integer', Rule::exists('drivers', 'id')],
            'default_origin_type' => ['required', Rule::in(['AST', 'MESS'])],
            'mess_location_id' => ['present', Rule::requiredIf($this->input('default_origin_type') === 'MESS'), 'nullable', 'integer', Rule::exists('locations', 'id')->where('type', 'MESS'), Rule::prohibitedIf($this->input('default_origin_type') === 'AST')],
            'pickup_time' => ['present', 'nullable', 'date_format:H:i'],
            'revision' => [$this->isMethod('POST') ? 'prohibited' : 'required', 'string', 'size:64'],
        ];
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $field) {
            $rules[$field] = ['prohibited'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['required' => ':attribute wajib diisi.', 'present' => ':attribute wajib dikirim.', 'exists' => ':attribute tidak tersedia.', 'unique' => 'Akun ini sudah memiliki profil User.', 'prohibited' => ':attribute tidak dapat diubah melalui formulir ini.', 'revision.required' => 'Muat ulang User sebelum menyimpan.'];
    }

    public function attributes(): array
    {
        return ['user_id' => 'Akun User', 'default_driver_id' => 'Driver default', 'default_origin_type' => 'Asal kendaraan', 'mess_location_id' => 'MESS', 'pickup_time' => 'Jam jemput', 'revision' => 'Versi data'];
    }
}
