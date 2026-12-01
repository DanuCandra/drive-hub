<?php

namespace App\Http\Requests\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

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
            'start_at' => ['bail', 'required', 'string', 'date_format:Y-m-d\TH:i:s.u\Z,Y-m-d\TH:i:s.v\Z,Y-m-d\TH:i:s\Z', 'after_or_equal:0001-01-01T00:00:00Z', 'before_or_equal:now'],
            'end_at' => ['bail', 'required', 'string', 'date_format:Y-m-d\TH:i:s.u\Z,Y-m-d\TH:i:s.v\Z,Y-m-d\TH:i:s\Z', 'after_or_equal:start_at', 'before_or_equal:now'],
            'revision' => ['required', 'string', 'size:64'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['start_at' => 'waktu masuk', 'end_at' => 'waktu pulang', 'notes' => 'catatan', 'revision' => 'versi absensi'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'start_at.date_format' => 'Format waktu masuk tidak valid.',
            'end_at.date_format' => 'Format waktu pulang tidak valid.',
            'end_at.after_or_equal' => 'Waktu pulang harus sama atau setelah waktu masuk.',
            'start_at.before_or_equal' => 'Waktu masuk tidak boleh melebihi waktu sekarang.',
            'end_at.before_or_equal' => 'Waktu pulang tidak boleh melebihi waktu sekarang.',
        ];
    }

    /** @return array<callable(Validator):void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['start_at', 'end_at'])) {
                return;
            }
            if (CarbonImmutable::parse($this->input('end_at'), 'UTC')->lessThan(CarbonImmutable::parse($this->input('start_at'), 'UTC'))) {
                $validator->errors()->add('end_at', 'Waktu pulang harus sama atau setelah waktu masuk.');
            }
        }];
    }
}
