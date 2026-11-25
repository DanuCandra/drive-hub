<?php

namespace App\Models;

use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['plate_number', 'name', 'vehicle_type', 'is_active'])]
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'created_at' => UtcDateTimeCast::class,
            'updated_at' => UtcDateTimeCast::class,
        ];
    }

    /** @return HasMany<Driver, $this> */
    public function defaultDrivers(): HasMany
    {
        return $this->hasMany(Driver::class, 'default_vehicle_id');
    }

    /** @return HasMany<WorkSessionService, $this> */
    public function services(): HasMany
    {
        return $this->hasMany(WorkSessionService::class, 'vehicle_id');
    }
}
