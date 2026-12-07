<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveDriverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('master.drivers.'.($this->isMethod('POST') ? 'create' : 'edit')) ?? false;
    }

    public function rules(): array
    {
        $rules = [
            'user_id' => $this->isMethod('POST') ? ['required', 'integer', Rule::exists('users', 'id')->where('role', 'driver'), Rule::unique('drivers', 'user_id')] : ['prohibited'],
            'default_vehicle_id' => ['present', 'nullable', 'integer', Rule::exists('vehicles', 'id')],
            'default_vehicle_origin' => ['sometimes', 'nullable', 'string', Rule::in(['AST', 'MESS'])],
            'revision' => [$this->isMethod('POST') ? 'prohibited' : 'required', 'string', 'size:64'],
        ];
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $field) {
            $rules[$field] = ['prohibited'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['required' => ':attribute wajib diisi.', 'present' => ':attribute wajib dikirim.', 'exists' => ':attribute tidak tersedia.', 'unique' => 'Akun ini sudah memiliki profil Driver.', 'prohibited' => ':attribute tidak dapat diubah melalui formulir ini.', 'revision.required' => 'Muat ulang Driver sebelum menyimpan.', 'default_vehicle_origin.in' => 'Pilih asal kendaraan AST atau MESS.'];
    }

    public function attributes(): array
    {
        return ['user_id' => 'Akun Driver', 'default_vehicle_id' => 'Kendaraan default', 'default_vehicle_origin' => 'Asal kendaraan default', 'default_passenger_id' => 'User default', 'is_active' => 'Status aktif', 'revision' => 'Versi data'];
    }
}
