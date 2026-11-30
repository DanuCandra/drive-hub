<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_flags', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_id')->constrained('work_sessions')->noActionOnDelete();
            $table->string('code', 60);
            $table->enum('phase', ['general', 'departure', 'return'])->default('general');
            $table->enum('severity', ['info', 'warning', 'critical'])->default('warning');
            $table->enum('status', ['open', 'accepted', 'corrected', 'resolved'])->default('open');
            $table->integer('actual_minutes')->nullable();
            $table->unsignedInteger('standard_minutes')->nullable();
            $table->integer('deviation_minutes')->nullable()->comment('Signed actual minus standard; may be early or late');
            $table->unsignedInteger('tolerance_minutes')->nullable();
            $table->json('details')->nullable();
            $table->dateTime('detected_at', 6);
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->dateTime('reviewed_at', 6)->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps(6);
            $table->unique(['work_session_id', 'code', 'phase'], 'flags_session_code_phase_unique');
            $table->index(['status', 'detected_at']);
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [attendance_flags] ADD CONSTRAINT [attendance_flags_values_check] CHECK (([standard_minutes] IS NULL OR [standard_minutes] >= 0) AND ([tolerance_minutes] IS NULL OR [tolerance_minutes] >= 0))'
            );
            Schema::getConnection()->statement(
                'ALTER TABLE [attendance_flags] ADD CONSTRAINT [attendance_flags_details_check] CHECK ([details] IS NULL OR ISJSON([details]) = 1)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_flags');
    }
};
