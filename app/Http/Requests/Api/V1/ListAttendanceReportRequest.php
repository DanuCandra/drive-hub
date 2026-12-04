<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ListAttendanceReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('reports.view')
            && (! $this->routeIs('api.v1.admin.reports.attendance.export') || $this->user()->can('reports.export'));
    }

    protected function prepareForValidation(): void
    {
        $today = now('Asia/Jakarta');
        if ($this->route('period') === 'monthly') {
            if (! $this->hasAny(['date_from', 'date_to', 'month'])) {
                $this->merge(['date_from' => $today->copy()->startOfMonth()->toDateString(), 'date_to' => $today->endOfMonth()->toDateString()]);
            }
        } else {
            $this->mergeIfMissing(['date_from' => $today->toDateString(), 'date_to' => $this->input('date_from', $today->toDateString())]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $monthly = $this->route('period') === 'monthly';
        $legacyMonth = $monthly && ! $this->hasAny(['date_from', 'date_to']);

        return [
            ...($legacyMonth
                ? ['month' => ['required', 'date_format:Y-m', 'not_regex:/^0000-/']]
                : [
                    'date_from' => ['required', 'date_format:Y-m-d', 'after_or_equal:0001-01-01'],
                    'date_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:date_from'],
                ]),
            'driver_id' => ['nullable', 'integer', 'min:1', 'exists:drivers,id'],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:21474836'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
            'sort' => ['nullable', $monthly ? 'in:driver,work_days,duration_minutes' : 'in:service_date,driver,start_at,end_at,duration_minutes,status'],
            'direction' => ['nullable', 'in:asc,desc'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'month.date_format' => 'Bulan tidak valid.',
            'date_from.date_format' => 'Tanggal mulai tidak valid.',
            'date_to.date_format' => 'Tanggal akhir tidak valid.',
            'date_to.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
            'driver_id.exists' => 'Driver tidak ditemukan.',
        ];
    }
}
