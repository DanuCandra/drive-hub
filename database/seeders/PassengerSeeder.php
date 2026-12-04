<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class PassengerSeeder extends Seeder
{
    public function run(): void
    {
        DevelopmentSeeder::ensureAllowed();

        foreach (DevelopmentSeeder::PASSENGERS as $passenger) {
            $driverUserId = DevelopmentSeeder::id('users', ['nik' => $passenger['driver']]);
            DevelopmentSeeder::record('passengers', ['user_id' => DevelopmentSeeder::id('users', ['nik' => $passenger['nik']])], [
                'default_driver_id' => DevelopmentSeeder::id('drivers', ['user_id' => $driverUserId]),
                'mess_location_id' => DevelopmentSeeder::id('locations', ['code' => $passenger['mess']]),
            ]);
        }
    }
}
