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
        $recipients = [];

        foreach (['ga@example.test' => 'Tim GA', 'it@example.test' => 'Tim IT'] as $email => $name) {
            $recipients[] = DevelopmentSeeder::record('report_recipients', ['email' => $email], ['name' => $name]);
        }

        foreach ([
            ['code' => 'DAILY', 'name' => 'Laporan harian', 'frequency' => 'daily', 'day_of_month' => null],
            ['code' => 'MONTHLY', 'name' => 'Laporan bulanan', 'frequency' => 'monthly', 'day_of_month' => 1],
        ] as $schedule) {
            $scheduleId = DevelopmentSeeder::record('report_schedules', ['code' => $schedule['code']], [
                ...$schedule, 'send_time' => '07:00:00', 'timezone' => 'Asia/Jakarta',
                'is_enabled' => false, 'created_by_user_id' => $staffId, 'updated_by_user_id' => $staffId,
            ]);

            foreach ($recipients as $recipientId) {
                $identity = ['report_schedule_id' => $scheduleId, 'report_recipient_id' => $recipientId];

                if (! DB::table('report_schedule_recipients')->where($identity)->exists()) {
                    DB::table('report_schedule_recipients')->insert($identity);
                }
            }
        }
    }
}
