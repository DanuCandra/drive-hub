<?php

namespace App\Http\Requests\Api\V1;

use App\AdminPermissions;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SendReportTestRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $group = AdminPermissions::reportGroup((string) $this->route('frequency'));

        return $this->user()?->can(['settings.test', "$group.view", "$group.export"]) ?? false;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'request_id' => ['required', 'uuid'],
        ];
    }
}
