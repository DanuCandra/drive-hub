<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminOverviewResource extends JsonResource
{
    /** @return array{drivers: int, active_drivers: int, users: int, vehicles: int, locations: int, updated_at: string, operations: ?array<string, mixed>} */
    public function toArray(Request $request): array
    {
        return [
            'drivers' => (int) $this->resource['drivers'],
            'active_drivers' => (int) $this->resource['active_drivers'],
            'users' => (int) $this->resource['users'],
            'vehicles' => (int) $this->resource['vehicles'],
            'locations' => (int) $this->resource['locations'],
            'updated_at' => $this->resource['updated_at'],
            'operations' => $this->resource['operations'],
        ];
    }
}
