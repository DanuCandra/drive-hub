<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_id')->constrained('work_sessions')->noActionOnDelete();
            $table->foreignId('revised_by_user_id')->constrained('users')->noActionOnDelete();
            $table->unsignedInteger('revision_number');
            $table->dateTime('before_start_at', 6)->nullable();
            $table->dateTime('before_end_at', 6)->nullable();
            $table->unsignedInteger('before_duration_minutes')->nullable();
            $table->dateTime('after_start_at', 6)->nullable();
            $table->dateTime('after_end_at', 6)->nullable();
            $table->unsignedInteger('after_duration_minutes')->nullable();
            $table->text('notes')->nullable()->comment('Optional staff note; no mandatory reason field');
            $table->json('evidence')->nullable();
            $table->dateTime('revised_at', 6);
            $table->unique(['work_session_id', 'revision_number'], 'revisions_session_number_unique');
            $table->index(['revised_by_user_id', 'revised_at'], 'revisions_actor_time_index');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [attendance_revisions] ADD CONSTRAINT [attendance_revisions_values_check] CHECK ([revision_number] > 0 AND ([before_duration_minutes] IS NULL OR [before_duration_minutes] >= 0) AND ([after_duration_minutes] IS NULL OR [after_duration_minutes] >= 0) AND ([after_end_at] IS NULL OR [after_start_at] IS NULL OR [after_end_at] >= [after_start_at]))'
            );
            Schema::getConnection()->statement(
                'ALTER TABLE [attendance_revisions] ADD CONSTRAINT [attendance_revisions_evidence_check] CHECK ([evidence] IS NULL OR ISJSON([evidence]) = 1)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_revisions');
    }
};
