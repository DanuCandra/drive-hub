<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_schedule_id')->nullable()->constrained('report_schedules')->noActionOnDelete();
            $table->uuid('generation_key')->unique();
            $table->unsignedBigInteger('send_time_version')->default(0);
            $table->enum('report_type', ['daily', 'monthly']);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->dateTime('snapshot_at', 6)->comment('Data cutoff; a correction requires a new report run, not overwriting the sent file');
            $table->enum('status', ['pending', 'processing', 'generated', 'failed'])->default('pending');
            $table->string('file_disk', 40)->nullable();
            $table->string('file_path', 500)->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->json('parameters')->nullable()->comment('Frozen report parameters and summary');
            $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->dateTime('generated_at', 6)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps(6);
            $table->index(['report_type', 'period_start', 'period_end'], 'report_runs_period_index');
            $table->index(['report_schedule_id', 'created_at'], 'report_runs_schedule_time_index');
        });

        Schema::create('report_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_run_id')->constrained('report_runs')->noActionOnDelete();
            $table->foreignId('report_recipient_id')->nullable()->constrained('report_recipients')->noActionOnDelete();
            $table->string('email', 254)->comment('Recipient snapshot retained for the delivered report');
            $table->string('recipient_name', 150)->nullable();
            $table->enum('status', ['pending', 'sending', 'sent', 'failed'])->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->dateTime('queued_at', 6)->nullable();
            $table->dateTime('sent_at', 6)->nullable();
            $table->dateTime('failed_at', 6)->nullable();
            $table->string('provider_message_id', 255)->nullable();
            $table->text('error_message')->nullable();
            $table->timestamps(6);
            $table->unique(['report_run_id', 'email'], 'deliveries_run_email_unique');
            $table->index(['status', 'queued_at']);
        });

        $connection = Schema::getConnection();
        if ($connection->getDriverName() === 'sqlsrv') {
            $connection->statement(
                'ALTER TABLE [report_runs] ADD CONSTRAINT [report_runs_period_check] CHECK ([period_end] >= [period_start] AND [row_count] >= 0)'
            );
            $connection->statement(
                'ALTER TABLE [report_runs] ADD CONSTRAINT [report_runs_parameters_check] CHECK ([parameters] IS NULL OR ISJSON([parameters]) = 1)'
            );
            $connection->statement(
                'ALTER TABLE [report_deliveries] ADD CONSTRAINT [report_deliveries_attempts_check] CHECK ([attempts] >= 0)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('report_deliveries');
        Schema::dropIfExists('report_runs');
    }
};
