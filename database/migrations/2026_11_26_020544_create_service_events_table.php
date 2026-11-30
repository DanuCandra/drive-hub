<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_service_id')->constrained('work_session_services')->noActionOnDelete();
            $table->foreignId('recorded_by_user_id')->constrained('users')->noActionOnDelete();
            $table->enum('event_type', ['drive_in', 'user_boarded', 'user_dropped_off']);
            $table->uuid('idempotency_key')->unique();
            $table->dateTime('recorded_at', 6);
            $table->dateTime('received_at', 6);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_meters', 10, 2);
            $table->dateTime('location_captured_at', 6);
            $table->boolean('recorded_offline')->default(false);
            $table->foreignId('sync_event_id')->nullable()->constrained('sync_events')->noActionOnDelete();
            $table->dateTime('created_at', 6);
            $table->unique(['work_session_service_id', 'event_type'], 'service_events_service_type_unique');
            $table->index(['recorded_by_user_id', 'recorded_at'], 'service_events_actor_time_index');
            $table->index('sync_event_id');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [service_events] ADD CONSTRAINT [service_events_coordinates_check] CHECK ([latitude] BETWEEN -90 AND 90 AND [longitude] BETWEEN -180 AND 180 AND [accuracy_meters] >= 0)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_events');
    }
};
