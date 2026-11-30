<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class SavePassengerStandardsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('master.passengers.view')
            && $this->user()->can('master.standards.view')
            && collect(['create', 'edit', 'delete'])->contains(
                fn (string $action): bool => $this->user()->can('master.standards.'.$action)
            );
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'revision' => ['required', 'string', 'size:64'],
            'outbound_minutes' => ['present', 'nullable', 'integer', 'min:0', 'max:2147483647'],
            'return_minutes' => ['present', 'nullable', 'integer', 'min:0', 'max:2147483647'],
        ];
        foreach (array_diff(array_keys($this->all()), ['revision', 'outbound_minutes', 'return_minutes']) as $field) {
            $rules[$field] = ['prohibited'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'required' => ':attribute wajib diisi.',
            'prohibited' => ':attribute tidak dapat diubah melalui formulir ini.',
            'min' => 'Durasi minimal 0 menit.',
            'integer' => 'Durasi harus berupa menit bulat.',
            'max' => 'Durasi terlalu besar.',
        ];
    }
}
