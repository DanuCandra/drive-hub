<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ApiStatusResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'application' => 'AST DriveHub',
            'api_version' => 'v1',
            'server_time' => $this->resource['server_time'],
            'service_timezone' => 'Asia/Jakarta',
            'sync_protocol_version' => 1,
        ];
    }
}
