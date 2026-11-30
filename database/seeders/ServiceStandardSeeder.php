<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ServiceStandardSeeder extends Seeder
{
    public function run(): void
    {
        DevelopmentSeeder::ensureAllowed();
        $staffId = DevelopmentSeeder::id('users', ['nik' => 'IT001']);

        DevelopmentSeeder::record('attendance_policies', ['code' => 'DEFAULT'], [
            'return_late_tolerance_minutes' => null,
            'updated_by_user_id' => $staffId,
        ]);

        foreach (DevelopmentSeeder::PASSENGERS as $passenger) {
            $passengerId = DevelopmentSeeder::id('passengers', ['user_id' => DevelopmentSeeder::id('users', ['nik' => $passenger['nik']])]);
            $profile = DB::table('passengers')->find($passengerId);
            if ($profile->default_origin_type !== 'AST') {
                continue;
            }
            DevelopmentSeeder::record('service_standards', ['passenger_id' => $passengerId], [
                'outbound_minutes' => $passenger['return_minutes'],
                'return_minutes' => $passenger['return_minutes'],
                'created_by_user_id' => $staffId,
                'updated_by_user_id' => $staffId,
            ]);
        }
    }
}
