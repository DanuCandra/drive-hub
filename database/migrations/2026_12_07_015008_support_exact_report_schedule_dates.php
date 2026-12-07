<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $connection = Schema::getConnection();
        $sqlServer = $connection->getDriverName() === 'sqlsrv';
        if ($sqlServer) {
            $connection->statement('ALTER TABLE [report_schedules] DROP CONSTRAINT [report_schedules_timing_check]');
        }
        Schema::table('report_schedules', function (Blueprint $table): void {
            $table->renameColumn('period_from_month', 'period_start');
            $table->renameColumn('period_to_month', 'period_end');
        });

        foreach ($connection->table('report_schedules')->whereNotNull('period_end')->get(['id', 'period_end']) as $schedule) {
            $end = CarbonImmutable::parse(substr($schedule->period_end, 0, 10), 'Asia/Jakarta')->endOfMonth()->toDateString();
            $connection->table('report_schedules')->where('id', $schedule->id)->update(['period_end' => $end]);
        }

        if ($sqlServer) {
            $connection->statement(<<<'SQL'
                ALTER TABLE [report_schedules] ADD CONSTRAINT [report_schedules_timing_check] CHECK (
                    ([frequency] = 'daily' AND [day_of_month] IS NULL AND [period_start] IS NULL
                        AND [period_end] IS NULL AND [send_on_date] IS NULL)
                    OR ([frequency] = 'monthly' AND [day_of_month] IS NOT NULL AND [day_of_month] BETWEEN 1 AND 31
                        AND (([period_start] IS NULL AND [period_end] IS NULL AND [send_on_date] IS NULL)
                          OR ([period_start] IS NOT NULL AND [period_end] IS NOT NULL AND [send_on_date] IS NOT NULL
                            AND [period_start] <= [period_end] AND [send_on_date] > [period_end])))
                )
                SQL);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $connection = Schema::getConnection();
        $sqlServer = $connection->getDriverName() === 'sqlsrv';
        $schedules = $connection->table('report_schedules')->whereNotNull('period_end')->get(['id', 'period_start', 'period_end']);
        foreach ($schedules as $schedule) {
            $end = CarbonImmutable::parse(substr($schedule->period_end, 0, 10), 'Asia/Jakarta');
            if (substr($schedule->period_start, 8, 2) !== '01' || $end->day !== $end->daysInMonth) {
                throw new RuntimeException('Skema sebelumnya hanya mendukung bulan penuh. Rentang tanggal tersimpan perlu dipertahankan.');
            }
        }
        if ($sqlServer) {
            $connection->statement('ALTER TABLE [report_schedules] DROP CONSTRAINT [report_schedules_timing_check]');
        }
        Schema::table('report_schedules', function (Blueprint $table): void {
            $table->renameColumn('period_start', 'period_from_month');
            $table->renameColumn('period_end', 'period_to_month');
        });
        foreach ($schedules as $schedule) {
            $connection->table('report_schedules')->where('id', $schedule->id)->update([
                'period_to_month' => substr($schedule->period_end, 0, 7).'-01',
            ]);
        }
        if ($sqlServer) {
            $connection->statement(<<<'SQL'
                ALTER TABLE [report_schedules] ADD CONSTRAINT [report_schedules_timing_check] CHECK (
                    ([frequency] = 'daily' AND [day_of_month] IS NULL AND [period_from_month] IS NULL
                        AND [period_to_month] IS NULL AND [send_on_date] IS NULL)
                    OR ([frequency] = 'monthly' AND [day_of_month] IS NOT NULL AND [day_of_month] BETWEEN 1 AND 31
                        AND (([period_from_month] IS NULL AND [period_to_month] IS NULL AND [send_on_date] IS NULL)
                          OR ([period_from_month] IS NOT NULL AND [period_to_month] IS NOT NULL AND [send_on_date] IS NOT NULL
                            AND DAY([period_from_month]) = 1 AND DAY([period_to_month]) = 1
                            AND [period_from_month] <= [period_to_month] AND [send_on_date] > EOMONTH([period_to_month]))))
                )
                SQL);
        }
    }
};
