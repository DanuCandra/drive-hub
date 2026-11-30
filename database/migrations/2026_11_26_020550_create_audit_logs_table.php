<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
            $table->index('occurred_at');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [audit_logs] ADD CONSTRAINT [audit_logs_before_json_check] CHECK ([before_values] IS NULL OR ISJSON([before_values]) = 1)'
            );
            Schema::getConnection()->statement(
                'ALTER TABLE [audit_logs] ADD CONSTRAINT [audit_logs_after_json_check] CHECK ([after_values] IS NULL OR ISJSON([after_values]) = 1)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
