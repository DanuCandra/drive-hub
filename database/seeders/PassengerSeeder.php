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
                'default_origin_type' => $passenger['origin'],
                'mess_location_id' => $passenger['mess'] === null ? null : DevelopmentSeeder::id('locations', ['code' => $passenger['mess']]),
                'pickup_time' => $passenger['pickup'].':00',
            ]);
        }
    }
}
