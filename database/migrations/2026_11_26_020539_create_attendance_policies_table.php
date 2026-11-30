<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_policies', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->unsignedInteger('return_early_tolerance_minutes')->nullable()->comment('Null means the threshold has not been configured');
            $table->unsignedInteger('return_late_tolerance_minutes')->nullable();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->timestamps(6);
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [attendance_policies] ADD CONSTRAINT [attendance_policies_tolerances_check] CHECK (([return_early_tolerance_minutes] IS NULL OR [return_early_tolerance_minutes] >= 0) AND ([return_late_tolerance_minutes] IS NULL OR [return_late_tolerance_minutes] >= 0))'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_policies');
    }
};
