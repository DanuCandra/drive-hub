<?php

namespace App\Models;

use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['plate_number', 'brand', 'model'])]
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_at' => UtcDateTimeCast::class,
            'updated_at' => UtcDateTimeCast::class,
        ];
    }

    /** @return HasMany<Driver, $this> */
    public function defaultDrivers(): HasMany
    {
        return $this->hasMany(Driver::class, 'default_vehicle_id');
    }

    /** @param Builder<Vehicle> $query */
    #[Scope]
    protected function matchingSearch(Builder $query, string $search): void
    {
        $escaped = str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $search);
        $term = '%'.$escaped.'%';
        $compact = str_replace([' ', '-'], '', $escaped);

        $query->where(function (Builder $vehicles) use ($term, $compact): void {
            $vehicles->whereRaw("plate_number LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("brand LIKE ? ESCAPE '!'", [$term])
                ->orWhereRaw("model LIKE ? ESCAPE '!'", [$term]);

            if ($compact !== '') {
                $vehicles->orWhereRaw("REPLACE(REPLACE(plate_number, ' ', ''), '-', '') LIKE ? ESCAPE '!'", ['%'.$compact.'%']);
            }
        });
    }
}
