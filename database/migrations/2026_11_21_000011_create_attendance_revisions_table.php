<?php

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
        Schema::create('attendance_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_id')->constrained()->noActionOnDelete();
            $table->foreignId('revised_by_user_id')->constrained('users')->noActionOnDelete();
            $table->unsignedInteger('revision_number');
            $table->dateTime('before_start_at', 6)->nullable();
            $table->dateTime('before_end_at', 6)->nullable();
            $table->unsignedInteger('before_duration_minutes')->nullable();
            $table->dateTime('after_start_at', 6)->nullable();
            $table->dateTime('after_end_at', 6)->nullable();
            $table->unsignedInteger('after_duration_minutes')->nullable();
            $table->text('reason');
            $table->json('evidence')->nullable();
            $table->dateTime('revised_at', 6)->comment('UTC; append a new revision instead of replacing previous corrections');

            $table->unique(['work_session_id', 'revision_number'], 'attendance_revisions_session_number_unique');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [attendance_revisions] ADD CONSTRAINT [attendance_revisions_nonnegative_check] CHECK ([revision_number] >= 0 AND ([before_duration_minutes] IS NULL OR [before_duration_minutes] >= 0) AND ([after_duration_minutes] IS NULL OR [after_duration_minutes] >= 0))'
            );
            Schema::getConnection()->statement(
                'ALTER TABLE [attendance_revisions] ADD CONSTRAINT [attendance_revisions_evidence_json_check] CHECK ([evidence] IS NULL OR ISJSON([evidence]) = 1)'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_revisions');
    }
};
