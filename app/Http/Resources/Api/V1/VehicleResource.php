<?php

namespace App\Http\Resources\Api\V1;

use App\Models\Vehicle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class VehicleResource extends JsonResource
{
    /** @return array{id:string, plate_number:string, brand:string, model:string, revision:string} */
    public function toArray(Request $request): array
    {
        return ['id' => (string) $this->id, 'plate_number' => $this->plate_number, 'brand' => $this->brand, 'model' => $this->model, 'revision' => self::revision($this->resource)];
    }

    public static function revision(Vehicle $vehicle): string
    {
        return hash_hmac('sha256', json_encode($vehicle->only(['id', 'plate_number', 'brand', 'model']), JSON_THROW_ON_ERROR), config('app.key'));
    }
}
