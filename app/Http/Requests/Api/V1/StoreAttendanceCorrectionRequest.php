<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreAttendanceCorrectionRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('attendance.view') && $this->user()->can('attendance.edit');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'start_at' => ['bail', 'nullable', 'string', 'date_format:Y-m-d\TH:i:s.u\Z,Y-m-d\TH:i:s.v\Z,Y-m-d\TH:i:s\Z', 'after_or_equal:0001-01-01T00:00:00Z'],
            'end_at' => ['bail', 'nullable', 'string', 'date_format:Y-m-d\TH:i:s.u\Z,Y-m-d\TH:i:s.v\Z,Y-m-d\TH:i:s\Z', 'after_or_equal:0001-01-01T00:00:00Z'],
            'revision' => ['required', 'string', 'size:64'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['start_at' => 'waktu Clock In', 'end_at' => 'waktu Clock Out', 'reason' => 'alasan koreksi', 'revision' => 'versi absensi'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'start_at.date_format' => 'Format waktu Clock In tidak valid.',
            'end_at.date_format' => 'Format waktu Clock Out tidak valid.',
            'reason.required' => 'Isi alasan koreksi.',
        ];
    }
}
