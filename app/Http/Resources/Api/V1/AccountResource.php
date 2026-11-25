<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AccountResource extends JsonResource
{
    /** @return array{id: string, nik: string, name: string, role: string, is_active: bool, must_change_password: bool} */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->resource->getKey(),
            'nik' => (string) $this->resource->nik,
            'name' => $this->resource->name,
            'role' => $this->resource->role,
            'is_active' => (bool) $this->resource->is_active,
            'must_change_password' => (bool) $this->resource->must_change_password,
        ];
    }
}
