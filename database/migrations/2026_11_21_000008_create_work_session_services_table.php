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
        Schema::create('work_session_services', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_id')->constrained()->noActionOnDelete();
            $table->string('phase', 16)->comment('departure or return; one selected User per phase');
            $table->foreignId('passenger_id')->constrained()->noActionOnDelete();
            $table->foreignId('vehicle_id')->constrained()->noActionOnDelete();
            $table->string('origin_type', 4)->nullable()->comment('Morning vehicle origin, AST or MESS; determines the start formula');
            $table->string('destination_type', 4)->nullable()->comment('Final vehicle destination for return, AST or MESS; determines the end formula');
            $table->foreignId('origin_location_id')->nullable()->constrained('locations')->noActionOnDelete();
            $table->foreignId('destination_location_id')->nullable()->constrained('locations')->noActionOnDelete();
            $table->foreignId('passenger_location_id')->nullable()->constrained('locations')->noActionOnDelete();
            $table->foreignId('selected_by_user_id')->constrained('users')->noActionOnDelete();
            $table->dateTime('selected_at', 6)->comment('UTC audit event, never the attendance start time');
            $table->foreignId('service_standard_id')->nullable()->constrained()->noActionOnDelete();
            $table->unsignedInteger('standard_version')->nullable();
            $table->dateTime('standard_pickup_at', 6)->nullable()->comment('UTC schedule reference, never a substitute for actual confirmation');
            $table->unsignedInteger('standard_outbound_minutes')->nullable();
            $table->unsignedInteger('standard_return_minutes')->nullable();
            $table->json('selection_snapshot')->nullable()->comment('Selected identities, plate and locations as they were on the service date');
            $table->timestamps();

            $table->unique(['work_session_id', 'phase']);
            $table->index(['passenger_id', 'work_session_id'], 'work_services_passenger_session_index');
            $table->index(['vehicle_id', 'selected_at'], 'work_services_vehicle_selected_index');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [work_session_services] ADD CONSTRAINT [work_services_nonnegative_check] CHECK (([standard_version] IS NULL OR [standard_version] >= 0) AND ([standard_outbound_minutes] IS NULL OR [standard_outbound_minutes] >= 0) AND ([standard_return_minutes] IS NULL OR [standard_return_minutes] >= 0))'
            );
            Schema::getConnection()->statement(
                'ALTER TABLE [work_session_services] ADD CONSTRAINT [work_services_snapshot_json_check] CHECK ([selection_snapshot] IS NULL OR ISJSON([selection_snapshot]) = 1)'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('work_session_services');
    }
};
