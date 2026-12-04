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
            $table->dateTime('before_start_at', 6);
            $table->dateTime('before_end_at', 6)->nullable();
            $table->dateTime('after_start_at', 6);
            $table->dateTime('after_end_at', 6)->nullable();
            $table->string('reason', 1000);
            $table->dateTime('revised_at', 6);
            $table->unique(['work_session_id', 'revision_number']);
        });

        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->string('actor_role', 20)->nullable();
            $table->string('action', 100);
            $table->string('subject_type', 100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('before_values')->nullable();
            $table->json('after_values')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->dateTime('occurred_at', 6);
            $table->index(['subject_type', 'subject_id']);
            $table->index(['actor_user_id', 'occurred_at']);
            $table->index(['action', 'occurred_at']);
            $table->index('occurred_at');
        });

        $connection = Schema::getConnection();
        if ($connection->getDriverName() === 'sqlsrv') {
            $connection->statement(<<<'SQL'
                ALTER TABLE [attendance_revisions] ADD CONSTRAINT [attendance_revisions_time_and_reason_check] CHECK (
                    [revision_number] >= 1 AND LEN(LTRIM(RTRIM([reason]))) > 0
                    AND ([before_end_at] IS NULL OR [before_end_at] >= [before_start_at])
                    AND ([after_end_at] IS NULL OR [after_end_at] >= [after_start_at])
                    AND ([before_end_at] IS NULL OR [after_end_at] IS NOT NULL)
                )
                SQL);
            $connection->statement(<<<'SQL'
                ALTER TABLE [audit_logs] ADD CONSTRAINT [audit_logs_change_json_check] CHECK (
                    ([before_values] IS NULL OR ISJSON([before_values]) = 1)
                    AND ([after_values] IS NULL OR ISJSON([after_values]) = 1)
                )
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('attendance_revisions');
    }
};
