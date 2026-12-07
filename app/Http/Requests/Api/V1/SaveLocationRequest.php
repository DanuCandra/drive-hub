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
            'code' => ['bail', 'required', 'string', 'max:40', 'regex:/^[A-Z0-9]+(?:[-_][A-Z0-9]+)*$/', Rule::unique('locations', 'code')->ignore($record)],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::in(['AST', 'MESS'])],
            'latitude' => ['bail', 'required', 'numeric', 'between:-90,90', 'decimal:0,7'],
            'longitude' => ['bail', 'required', 'numeric', 'between:-180,180', 'decimal:0,7'],
            'radius_meters' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'revision' => [$this->isMethod('POST') ? 'prohibited' : 'required', 'string', 'size:64'],
        ];
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $field) {
            $rules[$field] = ['prohibited'];
        }

        return $rules;
    }

    public function attributes(): array
    {
        return ['code' => 'Kode lokasi', 'name' => 'Nama lokasi', 'type' => 'Jenis lokasi', 'latitude' => 'Latitude', 'longitude' => 'Longitude', 'radius_meters' => 'Radius'];
    }

    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.', 'unique' => ':attribute sudah digunakan.',
            'prohibited' => ':attribute tidak dapat diubah melalui formulir ini.',
            'code.regex' => 'Gunakan huruf, angka, tanda - atau _ untuk kode lokasi.',
            'revision.required' => 'Muat ulang lokasi sebelum menyimpan.',
            'numeric' => ':attribute harus berupa angka.',
            'between.numeric' => ':attribute harus antara :min dan :max.',
            'decimal' => ':attribute maksimal 7 angka desimal.',
            'radius_meters.integer' => 'Radius harus berupa meter bulat.',
            'radius_meters.min' => 'Radius minimal 1 meter.',
        ];
    }
}
