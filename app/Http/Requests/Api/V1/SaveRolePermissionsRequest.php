<?php

namespace App\Http\Requests\Api\V1;

use App\AdminPermissions;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveRolePermissionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === 'it';
    }

    public function rules(): array
    {
        $rules = ['permissions' => ['present', 'array', 'list', 'max:'.count(AdminPermissions::abilities())], 'permissions.*' => ['required', 'string', 'distinct', Rule::in(AdminPermissions::abilities())], 'revision' => ['required', 'string', 'size:64']];
        foreach (array_diff(array_keys($this->all()), ['permissions', 'revision']) as $key) {
            $rules[$key] = ['prohibited'];
        }

        return $rules;
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $permissions = $this->input('permissions');
            foreach ($permissions as $ability) {
                $group = substr($ability, 0, strrpos($ability, '.'));
                if (! in_array($group.'.view', $permissions, true)) {
                    $validator->errors()->add('permissions', 'Aktifkan izin Lihat untuk fitur yang memiliki izin tindakan.');
                    break;
                }
            }
        }];
    }

    public function messages(): array
    {
        return ['permissions.present' => 'Daftar izin wajib dikirim.', 'permissions.array' => 'Daftar izin tidak sesuai.', 'permissions.*.in' => 'Izin tidak dikenali.', 'permissions.*.distinct' => 'Izin tidak boleh berulang.', 'revision.required' => 'Muat ulang pengaturan sebelum menyimpan.', 'prohibited' => ':attribute tidak dapat diubah melalui formulir ini.'];
    }
}
