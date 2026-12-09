<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListReportDeliveriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('settings.view') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'frequency' => ['nullable', Rule::in(['daily', 'monthly'])],
            'status' => ['nullable', Rule::in(['pending', 'sending', 'sent', 'failed'])],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:21474836'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ];
    }
}
