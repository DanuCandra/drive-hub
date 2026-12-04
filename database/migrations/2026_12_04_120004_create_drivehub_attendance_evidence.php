<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('return_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_id')->constrained('work_sessions')->noActionOnDelete();
            $table->enum('destination_type', ['AST', 'MESS']);
            $table->foreignId('passenger_id')->nullable()->constrained('passengers')->noActionOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->noActionOnDelete();
            $table->foreignId('selected_by_user_id')->constrained('users')->noActionOnDelete();
            $table->uuid('idempotency_key')->unique();
            $table->dateTime('selected_at', 6);
            $table->dateTime('superseded_at', 6)->nullable();
            $table->json('selection_snapshot');
            $table->unique(['id', 'work_session_id'], 'return_assignments_session_reference_unique');
            $table->index(['work_session_id', 'selected_at']);
        });

        Schema::create('attendance_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_id')->constrained('work_sessions')->noActionOnDelete();
            $table->unsignedBigInteger('return_assignment_id')->nullable();
            $table->foreignId('recorded_by_user_id')->constrained('users')->noActionOnDelete();
            $table->enum('actor_role', ['driver', 'user', 'security']);
            $table->enum('event_type', ['clock_in', 'clock_out']);
            $table->enum('location_source', ['gps', 'master']);
            $table->foreignId('location_id')->constrained('locations')->noActionOnDelete();
            $table->string('location_name', 150);
            $table->enum('location_type', ['AST', 'MESS']);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy_meters', 10, 2)->nullable();
            $table->decimal('distance_meters', 12, 2)->nullable();
            $table->unsignedInteger('radius_meters_snapshot')->nullable();
            $table->dateTime('location_captured_at', 6)->nullable();
            $table->dateTime('recorded_at', 6);
            $table->dateTime('received_at', 6);
            $table->uuid('idempotency_key')->unique();
            $table->foreignId('sync_event_id')->nullable()->constrained('sync_events')->noActionOnDelete();
            $table->boolean('recorded_offline')->default(false);
            $table->dateTime('created_at', 6);

            $table->unique(['work_session_id', 'event_type']);
            $table->foreign(['return_assignment_id', 'work_session_id'], 'attendance_events_return_assignment_foreign')
                ->references(['id', 'work_session_id'])->on('return_assignments')->noActionOnDelete();
            $table->index(['location_id', 'recorded_at']);
            $table->index(['recorded_by_user_id', 'recorded_at']);
        });

        $connection = Schema::getConnection();
        $connection->statement(
            'CREATE UNIQUE INDEX return_assignments_one_current_per_session ON return_assignments (work_session_id) WHERE superseded_at IS NULL'
        );
        $connection->statement(
            'CREATE INDEX return_assignments_waiting_lookup ON return_assignments (destination_type, passenger_id, selected_at) WHERE superseded_at IS NULL'
        );
        $connection->statement(
            'CREATE UNIQUE INDEX attendance_events_sync_event_unique ON attendance_events (sync_event_id) WHERE sync_event_id IS NOT NULL'
        );

        if ($connection->getDriverName() === 'sqlsrv') {
            $connection->statement(<<<'SQL'
                ALTER TABLE [return_assignments] ADD CONSTRAINT [return_assignments_recipient_check] CHECK (
                    (([destination_type] = 'AST' AND [passenger_id] IS NULL)
                      OR ([destination_type] = 'MESS' AND [passenger_id] IS NOT NULL))
                    AND ([superseded_at] IS NULL OR [superseded_at] >= [selected_at])
                    AND ISJSON([selection_snapshot]) = 1
                )
                SQL);
            $connection->statement(<<<'SQL'
                ALTER TABLE [attendance_events] ADD CONSTRAINT [attendance_events_actor_check] CHECK (
                    ([event_type] = 'clock_in' AND [actor_role] = 'driver'
                        AND [return_assignment_id] IS NULL AND [location_source] = 'gps')
                    OR ([event_type] = 'clock_out' AND [return_assignment_id] IS NOT NULL
                        AND (([actor_role] = 'user' AND [location_type] = 'MESS' AND [location_source] = 'gps')
                          OR ([actor_role] = 'security' AND [location_type] = 'AST' AND [location_source] = 'master')))
                )
                SQL);
            $connection->statement(<<<'SQL'
                ALTER TABLE [attendance_events] ADD CONSTRAINT [attendance_events_coordinates_check] CHECK (
                    [latitude] BETWEEN -90 AND 90 AND [longitude] BETWEEN -180 AND 180
                    AND (([location_source] = 'gps' AND [location_captured_at] IS NOT NULL
                        AND [accuracy_meters] IS NOT NULL AND [accuracy_meters] >= 0
                        AND [radius_meters_snapshot] IS NOT NULL AND [radius_meters_snapshot] > 0
                        AND [distance_meters] IS NOT NULL AND [distance_meters] BETWEEN 0 AND [radius_meters_snapshot])
                      OR ([location_source] = 'master' AND [location_captured_at] IS NULL
                        AND [accuracy_meters] IS NULL AND [distance_meters] IS NULL AND [radius_meters_snapshot] IS NULL))
                )
                SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_events');
        Schema::dropIfExists('return_assignments');
    }
};
