<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminOverviewResource extends JsonResource
{
    /**
     * @return array{
     *     drivers: int,
     *     active_drivers: int,
     *     inactive_drivers: int,
     *     users: int,
     *     active_users: int,
     *     vehicles: int,
     *     locations: int,
     *     master_summary: array<string, int>,
     *     updated_at: string,
     *     operations: ?array<string, mixed>,
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            'drivers' => (int) $this->resource['drivers'],
            'active_drivers' => (int) $this->resource['active_drivers'],
            'inactive_drivers' => (int) $this->resource['inactive_drivers'],
            'users' => (int) $this->resource['users'],
            'active_users' => (int) $this->resource['active_users'],
            'vehicles' => (int) $this->resource['vehicles'],
            'locations' => (int) $this->resource['locations'],
            'master_summary' => $this->resource['master_summary'],
            'updated_at' => $this->resource['updated_at'],
            'operations' => $this->resource['operations'],
        ];
    }
}
