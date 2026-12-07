<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DriverSeeder extends Seeder
{
    public function run(): void
    {
        DevelopmentSeeder::ensureAllowed();

        foreach (DevelopmentSeeder::DRIVERS as $driver) {
            DevelopmentSeeder::record('drivers', ['user_id' => DevelopmentSeeder::id('users', ['nik' => $driver['nik']])], [
                'default_vehicle_id' => DevelopmentSeeder::id('vehicles', ['plate_number' => $driver['plate']]),
                'default_vehicle_origin' => $driver['origin'],
            ]);
        }
    }
}
