<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('locations', function (Blueprint $table): void {
            $table->unsignedInteger('return_late_tolerance_minutes')->nullable();
        });

        foreach (DB::table('attendance_policies')->whereNotNull('return_late_tolerance_minutes')->get() as $policy) {
            if ($policy->code === 'DEFAULT') {
                DB::table('locations')->update(['return_late_tolerance_minutes' => $policy->return_late_tolerance_minutes]);
            }

            DB::table('audit_logs')->insert([
                'action' => 'attendance_policy.return_limit_moved',
                'subject_type' => 'attendance_policy',
                'subject_id' => $policy->id,
                'before_values' => json_encode(['code' => $policy->code, 'return_late_tolerance_minutes' => $policy->return_late_tolerance_minutes], JSON_THROW_ON_ERROR),
                'occurred_at' => now('UTC'),
            ]);
        }

        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement("IF EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'attendance_policies_tolerances_check' AND parent_object_id = OBJECT_ID('attendance_policies')) ALTER TABLE [attendance_policies] DROP CONSTRAINT [attendance_policies_tolerances_check]");
            DB::statement('ALTER TABLE [locations] ADD CONSTRAINT [locations_return_late_tolerance_check] CHECK ([return_late_tolerance_minutes] >= 0)');
        }
        Schema::table('attendance_policies', function (Blueprint $table): void {
            $table->dropColumn('return_late_tolerance_minutes');
        });
    }

    /** Per-location values cannot be represented by a single global value. */
    public function down(): void
    {
        Schema::table('attendance_policies', function (Blueprint $table): void {
            $table->unsignedInteger('return_late_tolerance_minutes')->nullable();
        });

        $archived = DB::table('audit_logs')->where('action', 'attendance_policy.return_limit_moved')->orderByDesc('id')->get()->unique('subject_id');
        foreach ($archived as $audit) {
            $previous = json_decode($audit->before_values, true, flags: JSON_THROW_ON_ERROR);
            DB::table('attendance_policies')->where('id', $audit->subject_id)->where('code', $previous['code'])
                ->update(['return_late_tolerance_minutes' => $previous['return_late_tolerance_minutes']]);
        }

        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('ALTER TABLE [attendance_policies] ADD CONSTRAINT [attendance_policies_tolerances_check] CHECK ([return_late_tolerance_minutes] >= 0)');
            DB::statement('ALTER TABLE [locations] DROP CONSTRAINT [locations_return_late_tolerance_check]');
        }
        Schema::table('locations', function (Blueprint $table): void {
            $table->dropColumn('return_late_tolerance_minutes');
        });
    }
};
