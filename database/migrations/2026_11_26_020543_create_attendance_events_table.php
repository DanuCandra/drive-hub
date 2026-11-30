<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_id')->constrained('work_sessions')->noActionOnDelete();
            $table->foreignId('recorded_by_user_id')->constrained('users')->noActionOnDelete();
            $table->enum('event_type', ['clock_in', 'clock_out']);
            $table->foreignId('location_id')->constrained('locations')->noActionOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->dateTime('recorded_at', 6)->comment('UTC accepted actual time; corrections belong in attendance_revisions');
            $table->dateTime('received_at', 6);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_meters', 10, 2);
            $table->dateTime('location_captured_at', 6);
            $table->decimal('distance_meters', 12, 2);
            $table->unsignedInteger('radius_meters_snapshot');
            $table->json('location_snapshot')->comment('Frozen location coordinates, name, radius and clock-in standard');
            $table->boolean('recorded_offline')->default(false);
            $table->foreignId('sync_event_id')->nullable()->constrained('sync_events')->noActionOnDelete();
            $table->dateTime('created_at', 6);
            $table->unique(['work_session_id', 'event_type']);
            $table->index(['location_id', 'recorded_at']);
            $table->index('sync_event_id');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [attendance_events] ADD CONSTRAINT [attendance_events_geofence_check] CHECK ([latitude] BETWEEN -90 AND 90 AND [longitude] BETWEEN -180 AND 180 AND [accuracy_meters] >= 0 AND [distance_meters] >= 0 AND [radius_meters_snapshot] > 0 AND [distance_meters] <= [radius_meters_snapshot])'
            );
            Schema::getConnection()->statement(
                'ALTER TABLE [attendance_events] ADD CONSTRAINT [attendance_events_snapshot_check] CHECK (ISJSON([location_snapshot]) = 1)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_events');
    }
};
