<?php

namespace App\Http\Requests\Api\V1;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveMasterRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('master.'.$this->route('entity').'.'.($this->isMethod('POST') ? 'create' : 'edit')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $id = $this->route('record');
        $entity = $this->route('entity');
        $existing = $id ? match ($entity) {
            'accounts' => User::findOrFail($id), 'vehicles' => Vehicle::findOrFail($id),
            default => null,
        } : null;
        $nullableId = ['nullable', 'integer', 'min:1'];
        $rules = match ($entity) {
            'accounts' => [
                'nik' => ['required', 'string', 'max:50', Rule::unique('users', 'nik')->ignore($existing)],
                'name' => ['required', 'string', 'max:255'],
                'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($existing)],
                'role' => ['required', Rule::in($this->user()->role === 'it' ? ['driver', 'user', 'ga', 'it'] : ['driver', 'user'])],
                'is_active' => ['required', 'boolean'],
                'password' => $id ? ['prohibited'] : ['required', 'string', 'min:8', function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && strlen($value) > 72) {
                        $fail('Kata sandi maksimal 72 byte.');
                    }
                }],
            ],
            'drivers' => [
                'default_vehicle_id' => $nullableId, 'default_passenger_id' => $nullableId,
                'default_origin_type' => ['required', Rule::in(['AST', 'MESS'])],
                'default_return_destination_type' => ['required', Rule::in(['AST', 'MESS'])],
            ],
            'passengers' => [
                'default_driver_id' => $nullableId,
                'default_origin_type' => ['required', Rule::in(['AST', 'MESS'])],
            ],
            'vehicles' => [
                'plate_number' => ['required', 'string', 'max:20', Rule::unique('vehicles', 'plate_number')->ignore($existing)],
                'name' => ['required', 'string', 'max:150'], 'vehicle_type' => ['nullable', 'string', 'max:50'],
                'is_active' => ['required', 'boolean'],
            ],
            'standards' => [
                'passenger_id' => ['required', 'integer', 'min:1'], 'origin_type' => ['required', Rule::in(['AST', 'MESS'])],
                'pickup_time' => ['required', 'date_format:H:i'],
                'outbound_minutes' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
                'return_minutes' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            ],
            default => [],
        };
        $rules['reason'] = ['nullable', 'string', 'max:1000'];
        if ($id) {
            $rules['revision'] = ['required', 'string', 'size:64'];
        }
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $unexpected) {
            $rules[$unexpected] = ['prohibited'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.', 'unique' => ':attribute sudah digunakan.',
            'prohibited' => ':attribute tidak dapat diubah melalui formulir ini.',
            'in' => ':attribute tidak sesuai.', 'min.string' => ':attribute minimal :min karakter.',
            'revision.required' => 'Muat ulang data sebelum menyimpan.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'nik' => 'NIK', 'name' => 'Nama', 'email' => 'Email', 'role' => 'Role', 'password' => 'Password awal',
            'is_active' => 'Status aktif', 'reason' => 'Alasan', 'revision' => 'Versi data',
            'default_vehicle_id' => 'Kendaraan default', 'default_passenger_id' => 'User default',
            'default_driver_id' => 'Driver default', 'default_origin_type' => 'Asal kendaraan',
            'default_return_destination_type' => 'Tujuan pulang',
            'plate_number' => 'Nomor polisi', 'vehicle_type' => 'Jenis kendaraan',
            'passenger_id' => 'User', 'origin_type' => 'Asal kendaraan',
            'pickup_time' => 'Waktu jemput', 'outbound_minutes' => 'Durasi pergi', 'return_minutes' => 'Durasi kembali',
        ];
    }
}
