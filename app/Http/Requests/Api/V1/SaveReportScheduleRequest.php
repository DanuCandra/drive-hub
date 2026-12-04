<?php

namespace App\Http\Requests\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class SaveReportScheduleRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->can('settings.view') && $this->user()->can('settings.edit');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $monthly = $this->route('frequency') === 'monthly';
        $custom = $monthly && $this->input('period_mode') === 'custom';

        return [
            'send_time' => ['required', 'date_format:H:i'],
            'day_of_month' => $monthly && ! $custom ? ['required', 'integer', 'between:1,31'] : ['prohibited'],
            'period_mode' => $monthly ? ['sometimes', 'required', 'in:previous,custom'] : ['prohibited'],
            'period_from_month' => $custom ? ['required', 'date_format:Y-m'] : ['prohibited'],
            'period_to_month' => $custom ? ['required', 'date_format:Y-m', 'after_or_equal:period_from_month'] : ['prohibited'],
            'send_on_date' => $custom ? ['required', 'date_format:Y-m-d'] : ['prohibited'],
            'is_enabled' => ['required', 'boolean'],
            'recipients' => ['present', 'required_if:is_enabled,true', 'array', 'list', 'max:100'],
            'recipients.*' => ['required', 'string', 'email:rfc', 'max:254', 'distinct:ignore_case'],
            'revision' => ['required', 'string', 'size:64'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || $this->input('period_mode') !== 'custom') {
                return;
            }

            $lastDay = CarbonImmutable::parse($this->input('period_to_month').'-01', 'Asia/Jakarta')->endOfMonth()->toDateString();
            if ($this->input('send_on_date') <= $lastDay) {
                $validator->errors()->add('send_on_date', 'Tanggal kirim harus setelah bulan akhir laporan.');
            }
        });
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'send_time.required' => 'Isi jam kirim.',
            'send_time.date_format' => 'Isi jam kirim dalam format jam dan menit.',
            'day_of_month.required' => 'Pilih tanggal kirim bulanan.',
            'day_of_month.between' => 'Tanggal kirim harus antara 1 dan 31.',
            'period_from_month.required' => 'Pilih bulan awal.',
            'period_from_month.date_format' => 'Isi bulan awal dalam format YYYY-MM.',
            'period_to_month.required' => 'Pilih bulan akhir.',
            'period_to_month.date_format' => 'Isi bulan akhir dalam format YYYY-MM.',
            'period_to_month.after_or_equal' => 'Bulan akhir harus sama atau setelah bulan awal.',
            'send_on_date.required' => 'Pilih tanggal kirim.',
            'send_on_date.date_format' => 'Isi tanggal kirim dalam format YYYY-MM-DD.',
            'recipients.required_if' => 'Tambahkan minimal satu penerima untuk mengaktifkan jadwal.',
            'recipients.*.required' => 'Isi alamat email penerima.',
            'recipients.*.email' => 'Alamat email penerima tidak valid.',
            'recipients.*.distinct' => 'Alamat email penerima sudah ada dalam jadwal ini.',
        ];
    }
}
