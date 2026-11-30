<?php

namespace Database\Seeders;

use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReportScenarioSeeder extends Seeder
{
    public function run(): void
    {
        DevelopmentSeeder::ensureAllowed();
        $today = CarbonImmutable::today('Asia/Jakarta');
        $staffId = DevelopmentSeeder::id('users', ['nik' => 'IT001']);
        $previousMonth = $today->startOfMonth()->subDay();
        $cases = [
            ['key' => '30000000-0000-4000-8000-000000000001', 'schedule' => 'DAILY', 'type' => 'daily', 'from' => $today->subDay(), 'to' => $today->subDay(), 'status' => 'pending'],
            ['key' => '30000000-0000-4000-8000-000000000002', 'schedule' => 'MONTHLY', 'type' => 'monthly', 'from' => $previousMonth->startOfMonth(), 'to' => $previousMonth->endOfMonth(), 'status' => 'failed'],
        ];

        foreach ($cases as $case) {
            $runId = DevelopmentSeeder::record('report_runs', ['generation_key' => $case['key']], [
                'report_schedule_id' => DevelopmentSeeder::id('report_schedules', ['code' => $case['schedule']]),
                'report_type' => $case['type'], 'period_start' => $case['from']->toDateString(), 'period_end' => $case['to']->toDateString(),
                'snapshot_at' => now('UTC')->format('Y-m-d H:i:s.u'), 'status' => $case['status'],
                'requested_by_user_id' => $staffId, 'parameters' => json_encode(['seed_scenario' => 'report_states'], JSON_THROW_ON_ERROR),
                'error_message' => $case['status'] === 'failed' ? 'File laporan belum dapat dibuat.' : null,
            ]);

            foreach (DB::table('report_recipients')->get() as $recipient) {
                DevelopmentSeeder::record('report_deliveries', ['report_run_id' => $runId, 'email' => $recipient->email], [
                    'report_recipient_id' => $recipient->id, 'recipient_name' => $recipient->name, 'status' => 'pending', 'attempts' => 0,
                ]);
            }
        }
    }
}
