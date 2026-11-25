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
        Schema::create('sync_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_user_id')->constrained('users')->noActionOnDelete();
            $table->uuid('client_event_id')->unique();
            $table->uuid('device_id')->comment('Client installation identifier; never authentication evidence');
            $table->string('event_type', 40);
            $table->uuid('client_session_id')->comment('Local aggregate identifier for ordered offline actions');
            $table->unsignedInteger('base_version')->nullable()->comment('Client-observed session version; null is not the initial version zero');
            $table->foreignId('work_session_id')->nullable()->constrained()->noActionOnDelete();
            $table->uuid('depends_on_event_id')->nullable()->comment('Client event dependency; may arrive before its parent');
            $table->dateTime('client_recorded_at', 6)->comment('UTC client claim, distinct from an accepted attendance timestamp');
            $table->dateTime('received_at', 6)->comment('UTC server receipt timestamp');
            $table->dateTime('processed_at', 6)->nullable();
            $table->boolean('recorded_offline')->default(false);
            $table->string('status', 32)->default('received');
            $table->json('payload');
            $table->char('payload_hash', 64)->comment('Server-computed hash used to detect conflicting retries');
            $table->string('rejection_code', 64)->nullable();
            $table->timestamps(6);

            $table->index(['status', 'received_at'], 'sync_events_status_received_index');
            $table->index(['actor_user_id', 'client_session_id'], 'sync_events_actor_session_index');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [sync_events] ADD CONSTRAINT [sync_events_payload_json_check] CHECK (ISJSON([payload]) = 1)'
            );
            Schema::getConnection()->statement(
                'ALTER TABLE [sync_events] ADD CONSTRAINT [sync_events_base_version_nonnegative_check] CHECK ([base_version] IS NULL OR [base_version] >= 0)'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sync_events');
    }
};
