<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sync_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_user_id')->constrained('users')->noActionOnDelete();
            $table->uuid('client_event_id')->unique();
            $table->uuid('device_id');
            $table->string('event_type', 40);
            $table->uuid('client_session_id');
            $table->foreignId('work_session_id')->nullable()->constrained('work_sessions')->noActionOnDelete();
            $table->uuid('depends_on_event_id')->nullable();
            $table->unsignedInteger('base_version')->nullable();
            $table->dateTime('client_recorded_at', 6)->comment('Untrusted client clock claim; separate from server receipt and accepted event time');
            $table->dateTime('received_at', 6);
            $table->dateTime('processed_at', 6)->nullable();
            $table->boolean('recorded_offline')->default(false);
            $table->enum('status', ['received', 'pending', 'accepted', 'rejected', 'conflict'])->default('received');
            $table->json('payload');
            $table->char('payload_hash', 64);
            $table->string('rejection_code', 64)->nullable();
            $table->timestamps(6);
            $table->index(['status', 'received_at']);
            $table->index(['actor_user_id', 'client_session_id'], 'sync_actor_session_index');
            $table->index('depends_on_event_id');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [sync_events] ADD CONSTRAINT [sync_events_payload_check] CHECK (ISJSON([payload]) = 1)'
            );
            Schema::getConnection()->statement(
                'ALTER TABLE [sync_events] ADD CONSTRAINT [sync_events_version_check] CHECK ([base_version] IS NULL OR [base_version] >= 0)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_events');
    }
};
