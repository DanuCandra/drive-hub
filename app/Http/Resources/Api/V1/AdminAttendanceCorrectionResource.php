<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminAttendanceCorrectionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'changed' => $this->resource['changed'],
            'revision_number' => $this->resource['revision_number'],
            'recognized' => $this->resource['recognized'],
        ];
    }
}
