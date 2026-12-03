<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Location;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('master.locations.'.($this->isMethod('POST') ? 'create' : 'edit')) ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['code', 'name', 'type'] as $field) {
            if (! is_string($this->input($field))) {
                continue;
            }
            $value = preg_replace('/\s+/u', ' ', trim($this->input($field)));
            $this->merge([$field => $field === 'name' ? $value : mb_strtoupper($value)]);
        }
    }

    public function rules(): array
    {
        $record = $this->route('location') ? Location::findOrFail($this->route('location')) : null;
        $rules = [
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9]+(?:[-_][A-Z0-9]+)*$/', Rule::unique('locations', 'code')->ignore($record)],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(['AST', 'MESS'])],
            'latitude' => ['required', 'numeric', 'between:-90,90', 'decimal:0,7'],
            'longitude' => ['required', 'numeric', 'between:-180,180', 'decimal:0,7'],
            'radius_meters' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'clock_in_time' => ['required', 'date_format:H:i'],
            'clock_in_window_minutes' => ['sometimes', 'required', 'integer', 'between:0,1439'],
            'return_late_tolerance_minutes' => ['sometimes', 'nullable', 'integer', 'between:0,2147483647'],
            'revision' => [$this->isMethod('POST') ? 'prohibited' : 'required', 'string', 'size:64'],
        ];
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $field) {
            $rules[$field] = ['prohibited'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return ['code' => 'Kode lokasi', 'name' => 'Nama lokasi', 'type' => 'Jenis lokasi', 'latitude' => 'Latitude', 'longitude' => 'Longitude', 'radius_meters' => 'Radius', 'clock_in_time' => 'Jam masuk', 'clock_in_window_minutes' => 'Jendela Absen Masuk', 'return_late_tolerance_minutes' => 'Toleransi Absen Pulang'];
    }

    public function messages(): array
    {
        return ['required' => ':attribute wajib diisi.', 'unique' => ':attribute sudah digunakan.', 'prohibited' => ':attribute tidak dapat diubah melalui formulir ini.', 'code.regex' => 'Gunakan huruf, angka, tanda - atau _ untuk kode lokasi.', 'clock_in_time.date_format' => 'Gunakan jam dan menit yang valid.', 'clock_in_window_minutes.integer' => 'Gunakan menit bulat.', 'clock_in_window_minutes.between' => 'Masukkan 0–1439 menit.', 'revision.required' => 'Muat ulang lokasi sebelum menyimpan.'];
    }
}
