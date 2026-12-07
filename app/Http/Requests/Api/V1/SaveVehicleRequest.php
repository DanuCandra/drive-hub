<?php

namespace App\Http\Requests\Api\V1;

use App\Models\Vehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveVehicleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('master.vehicles.'.($this->isMethod('POST') ? 'create' : 'edit')) ?? false;
    }

    protected function prepareForValidation(): void
    {
        foreach (['plate_number', 'brand', 'model'] as $key) {
            if (! is_string($this->input($key))) {
                continue;
            }
            $value = preg_replace('/\s+/u', ' ', trim($this->input($key)));
            if ($key === 'plate_number') {
                $value = mb_strtoupper($value);
                if (preg_match('/^([A-Z]{1,3})([0-9]{1,4})([A-Z]{0,3})$/', str_replace([' ', '-'], '', $value), $parts)) {
                    $value = trim($parts[1].' '.$parts[2].' '.$parts[3]);
                }
            }
            $this->merge([$key => $value]);
        }
    }

    public function rules(): array
    {
        $existing = $this->route('vehicle') ? Vehicle::findOrFail($this->route('vehicle')) : null;
        $rules = [
            'plate_number' => ['bail', 'required', 'string', 'max:20', 'regex:/^[A-Z0-9]+(?:[ -][A-Z0-9]+)*$/', Rule::unique('vehicles', 'plate_number')->ignore($existing)],
            'brand' => ['required', 'string', 'max:80'], 'model' => ['required', 'string', 'max:100'],
            'revision' => [$this->isMethod('POST') ? 'prohibited' : 'required', 'string', 'size:64'],
        ];
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $key) {
            $rules[$key] = ['prohibited'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return ['required' => ':attribute wajib diisi.', 'unique' => ':attribute sudah digunakan.', 'max.string' => ':attribute maksimal :max karakter.', 'plate_number.regex' => 'Format plat nomor tidak sesuai.', 'prohibited' => ':attribute tidak dapat diubah melalui formulir ini.', 'revision.required' => 'Muat ulang kendaraan sebelum menyimpan.'];
    }

    public function attributes(): array
    {
        return ['plate_number' => 'Plat nomor', 'brand' => 'Brand', 'model' => 'Model', 'revision' => 'Versi data'];
    }
}
