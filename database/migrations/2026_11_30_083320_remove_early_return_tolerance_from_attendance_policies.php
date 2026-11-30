<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('attendance_policies')->whereNotNull('return_early_tolerance_minutes')->get() as $policy) {
            DB::table('audit_logs')->insert([
                'action' => 'attendance_policy.early_limit_removed', 'subject_type' => 'attendance_policy', 'subject_id' => $policy->id,
                'before_values' => json_encode(['code' => $policy->code, 'return_early_tolerance_minutes' => $policy->return_early_tolerance_minutes], JSON_THROW_ON_ERROR),
                'after_values' => json_encode(['late_only' => true], JSON_THROW_ON_ERROR), 'occurred_at' => now('UTC'),
            ]);
        }
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement("IF EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'attendance_policies_tolerances_check' AND parent_object_id = OBJECT_ID('attendance_policies')) ALTER TABLE [attendance_policies] DROP CONSTRAINT [attendance_policies_tolerances_check]");
        }
        Schema::table('attendance_policies', function (Blueprint $table): void {
            $table->dropColumn('return_early_tolerance_minutes');
        });
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('ALTER TABLE [attendance_policies] ADD CONSTRAINT [attendance_policies_tolerances_check] CHECK ([return_late_tolerance_minutes] IS NULL OR [return_late_tolerance_minutes] >= 0)');
        }
    }

    /** Removed values remain in audit history; rollback restores only a nullable column. */
    public function down(): void
    {
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('ALTER TABLE [attendance_policies] DROP CONSTRAINT [attendance_policies_tolerances_check]');
        }
        Schema::table('attendance_policies', function (Blueprint $table): void {
            $table->unsignedInteger('return_early_tolerance_minutes')->nullable();
        });
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('ALTER TABLE [attendance_policies] ADD CONSTRAINT [attendance_policies_tolerances_check] CHECK (([return_late_tolerance_minutes] IS NULL OR [return_late_tolerance_minutes] >= 0) AND ([return_early_tolerance_minutes] IS NULL OR [return_early_tolerance_minutes] >= 0))');
        }
    }
};
