<?php

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminAccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id, 'nik' => $this->nik, 'name' => $this->name, 'role' => $this->role, 'is_active' => (bool) $this->is_active,
            'is_current_account' => $request->user()->is($this->resource),
            'revision' => self::revision($this->resource),
        ];
    }

    public static function revision(User $account): string
    {
        return hash_hmac('sha256', json_encode($account->only(['id', 'nik', 'name', 'role', 'is_active', 'password']), JSON_THROW_ON_ERROR), config('app.key'));
    }
}
