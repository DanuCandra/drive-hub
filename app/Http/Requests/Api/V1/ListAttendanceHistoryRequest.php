<?php

namespace App\Http\Requests\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class ListAttendanceHistoryRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $now = CarbonImmutable::now('Asia/Jakarta');
        $this->mergeIfMissing([
            'start' => $now->startOfMonth()->toDateString(),
            'end' => $now->endOfMonth()->toDateString(),
        ]);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after_or_equal:start'],
            'page' => ['nullable', 'integer', 'min:1', 'max:21474836'],
            'per_page' => ['nullable', 'integer', 'in:7,10,25,50,100'],
            'q' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'start.date_format' => 'Tanggal mulai tidak valid.',
            'end.date_format' => 'Tanggal akhir tidak valid.',
            'end.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.',
        ];
    }
}
