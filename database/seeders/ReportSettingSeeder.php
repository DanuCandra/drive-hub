<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReportSettingSeeder extends Seeder
{
    public function run(): void
    {
        DevelopmentSeeder::ensureAllowed();
        $staffId = DevelopmentSeeder::id('users', ['nik' => 'IT001']);

        foreach ([
            ['code' => 'DAILY', 'name' => 'Laporan harian', 'frequency' => 'daily', 'day_of_month' => null],
            ['code' => 'MONTHLY', 'name' => 'Laporan bulanan', 'frequency' => 'monthly', 'day_of_month' => 1],
        ] as $schedule) {
            if (DB::table('report_schedules')->where('code', $schedule['code'])->exists()) {
                continue;
            }

            $scheduleId = DevelopmentSeeder::record('report_schedules', ['code' => $schedule['code']], [
                ...$schedule, 'send_time' => '07:00:00', 'timezone' => 'Asia/Jakarta',
                'is_enabled' => false, 'created_by_user_id' => $staffId, 'updated_by_user_id' => $staffId,
            ]);

            foreach (['ga@example.test' => 'Tim GA', 'it@example.test' => 'Tim IT'] as $email => $name) {
                $recipientId = DevelopmentSeeder::record('report_recipients', ['email' => $email], ['name' => $name]);
                DB::table('report_schedule_recipients')->insert(['report_schedule_id' => $scheduleId, 'report_recipient_id' => $recipientId]);
            }
        }
    }
}
