<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class VehicleSeeder extends Seeder
{
    public function run(): void
    {
        DevelopmentSeeder::ensureAllowed();

        foreach (DevelopmentSeeder::DRIVERS as $driver) {
            DevelopmentSeeder::record('vehicles', ['plate_number' => $driver['plate']], [
                'brand' => $driver['brand'], 'model' => $driver['model'],
            ]);
        }

        DevelopmentSeeder::record('vehicles', ['plate_number' => 'H 1827 LW'], ['brand' => 'Toyota', 'model' => 'Innova']);
    }
}
