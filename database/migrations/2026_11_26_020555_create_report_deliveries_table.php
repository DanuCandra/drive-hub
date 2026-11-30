<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [report_deliveries] ADD CONSTRAINT [report_deliveries_attempts_check] CHECK ([attempts] >= 0)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('report_deliveries');
    }
};
