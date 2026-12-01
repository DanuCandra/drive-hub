<?php

namespace App\Http\Resources\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminAttendanceReviewResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id, 'action' => $this->action,
            'author' => $this->author_name, 'notes' => $this->notes,
            'reviewed_at' => CarbonImmutable::parse($this->reviewed_at, 'UTC')->toISOString(),
        ];
    }
}
