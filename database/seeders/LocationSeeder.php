<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    /**
     * Coordinates and radii are examples, not surveyed AST sites or management home coordinates.
     * Replace them with actual pins before testing real geofence acceptance.
     */
    public function run(): void
    {
        DevelopmentSeeder::ensureAllowed();
        $staffId = DevelopmentSeeder::id('users', ['nik' => 'IT001']);
        $locations = [
            ['code' => 'AST1', 'name' => 'AST 1', 'type' => 'AST', 'latitude' => -6.9000000, 'longitude' => 110.4000000, 'radius_meters' => 150, 'clock_in_time' => '05:30:00'],
            ['code' => 'AST2', 'name' => 'AST 2', 'type' => 'AST', 'latitude' => -6.9100000, 'longitude' => 110.4100000, 'radius_meters' => 150, 'clock_in_time' => '05:30:00'],
            ['code' => 'MESS-HARADA', 'name' => 'MESS Harada', 'type' => 'MESS', 'latitude' => -6.9200000, 'longitude' => 110.4200000, 'radius_meters' => 100, 'clock_in_time' => '06:00:00'],
            ['code' => 'MESS-KHOO', 'name' => 'MESS Khoo', 'type' => 'MESS', 'latitude' => -6.9300000, 'longitude' => 110.4300000, 'radius_meters' => 100, 'clock_in_time' => '06:00:00'],
            ['code' => 'MESS-ITO', 'name' => 'MESS Ito', 'type' => 'MESS', 'latitude' => -6.9400000, 'longitude' => 110.4400000, 'radius_meters' => 100, 'clock_in_time' => '06:00:00'],
            ['code' => 'MESS-HIBINO', 'name' => 'MESS Hibino', 'type' => 'MESS', 'latitude' => -6.9500000, 'longitude' => 110.4500000, 'radius_meters' => 100, 'clock_in_time' => '06:00:00'],
            ['code' => 'MESS-OMURA', 'name' => 'MESS Omura', 'type' => 'MESS', 'latitude' => -6.9600000, 'longitude' => 110.4600000, 'radius_meters' => 100, 'clock_in_time' => '06:00:00'],
        ];

        foreach ($locations as $location) {
            DevelopmentSeeder::record('locations', ['code' => $location['code']], [
                ...$location,
                'return_late_tolerance_minutes' => $location['type'] === 'MESS' ? 30 : 5,
                'created_by_user_id' => $staffId,
            ]);
        }
    }
}
