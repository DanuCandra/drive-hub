<?php

namespace App\Http\Requests\Api\V1;

use App\Models\AuditLog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListAdminAuditLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('audit.view') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', Rule::when($this->filled('date_from'), 'after_or_equal:date_from')],
            'group' => ['nullable', Rule::in(array_keys(AuditLog::GROUPS))],
            'category' => ['nullable', Rule::in(array_keys(AuditLog::CATEGORIES))],
            'actor_role' => ['nullable', Rule::in(AuditLog::ACTOR_ROLES)],
            'action' => ['nullable', Rule::in(array_keys(AuditLog::ACTIONS))],
            'q' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:21474836'],
            'per_page' => ['nullable', 'integer', 'in:10,25,50,100'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['date_to.after_or_equal' => 'Tanggal akhir harus sama atau setelah tanggal mulai.'];
    }
}
