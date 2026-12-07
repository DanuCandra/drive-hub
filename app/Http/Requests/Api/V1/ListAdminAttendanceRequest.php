<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ListAdminAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('attendance.view') ?? false;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'date_from' => $this->input('date_from', now('Asia/Jakarta')->startOfMonth()->toDateString()),
            'date_to' => $this->input('date_to', now('Asia/Jakarta')->toDateString()),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date_from' => ['required', 'date_format:Y-m-d'],
            'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'driver_id' => ['nullable', 'integer', 'min:1', 'exists:drivers,id'],
            'vehicle_id' => ['nullable', 'integer', 'min:1', 'exists:vehicles,id'],
            'location_id' => ['nullable', 'integer', 'min:1', 'exists:locations,id'],
            'destination' => ['nullable', 'in:AST,MESS'],
            'status' => ['nullable', 'in:open,completed'],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
            'sort' => ['nullable', 'in:service_date,driver,start_at,end_at,duration_minutes,status'],
            'direction' => ['nullable', 'in:asc,desc'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'date_from.required' => 'Pilih tanggal mulai.',
            'date_to.required' => 'Pilih tanggal sampai.',
            'date_from.date_format' => 'Tanggal mulai tidak valid.',
            'date_to.date_format' => 'Tanggal sampai tidak valid.',
            'date_to.after_or_equal' => 'Tanggal sampai harus sama atau setelah tanggal mulai.',
            'driver_id.exists' => 'Driver tidak ditemukan.',
            'vehicle_id.exists' => 'Kendaraan tidak ditemukan.',
            'location_id.exists' => 'Lokasi absensi tidak ditemukan.',
            'destination.in' => 'Jalur pulang tidak valid.',
            'status.in' => 'Status absensi tidak valid.',
        ];
    }
}
