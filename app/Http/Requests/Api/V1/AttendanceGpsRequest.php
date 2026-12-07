<?php

namespace App\Http\Requests\Api\V1;

use App\AttendanceGpsFix;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

abstract class AttendanceGpsRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    abstract protected function attendanceRules(): array;

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $rules = [
            'latitude' => ['bail', 'required', 'numeric', 'between:-90,90'],
            'longitude' => ['bail', 'required', 'numeric', 'between:-180,180'],
            'accuracy_meters' => ['bail', 'required', 'numeric', 'between:0,99999999.99'],
            'captured_at' => ['required', 'date_format:Y-m-d\TH:i:s.v\Z,Y-m-d\TH:i:s\Z'],
        ] + $this->attendanceRules();
        foreach (array_diff(array_keys($this->all()), array_keys($rules)) as $field) {
            $rules[$field] = ['prohibited'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'latitude.*' => 'Lokasi GPS tidak valid. Periksa lokasi kembali.',
            'longitude.*' => 'Lokasi GPS tidak valid. Periksa lokasi kembali.',
            'accuracy_meters.*' => 'Akurasi GPS belum dapat dipastikan.',
            'captured_at.*' => 'Waktu GPS tidak valid. Periksa lokasi kembali.',
        ];
    }

    public function gpsFix(): AttendanceGpsFix
    {
        return new AttendanceGpsFix(
            round((float) $this->validated('latitude'), 7),
            round((float) $this->validated('longitude'), 7),
            round((float) $this->validated('accuracy_meters'), 2),
            CarbonImmutable::parse($this->validated('captured_at'), 'UTC'),
        );
    }
}
