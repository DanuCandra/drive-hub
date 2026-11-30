<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ScenarioSeeder extends Seeder
{
    public function run(): void
    {
        DevelopmentSeeder::ensureAllowed();

        DB::transaction(function (): void {
            $this->call([DevelopmentSeeder::class, AttendanceScenarioSeeder::class, ReportScenarioSeeder::class]);
        });
    }
}
