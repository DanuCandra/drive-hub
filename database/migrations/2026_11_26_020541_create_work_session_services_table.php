<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_session_services', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_id')->constrained('work_sessions')->noActionOnDelete();
            $table->enum('phase', ['departure', 'return']);
            $table->foreignId('passenger_id')->constrained('passengers')->noActionOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->noActionOnDelete();
            $table->enum('origin_type', ['AST', 'MESS'])->comment('Selected User service group snapshot; not an automatic attendance formula');
            $table->foreignId('selected_by_user_id')->constrained('users')->noActionOnDelete();
            $table->dateTime('selected_at', 6);
            $table->dateTime('expected_pickup_at', 6)->nullable();
            $table->json('selection_snapshot')->nullable()->comment('Identities, vehicle plate and pickup defaults at selection time');
            $table->timestamps(6);
            $table->unique(['work_session_id', 'phase']);
            $table->index(['passenger_id', 'selected_at'], 'services_passenger_selected_index');
            $table->index(['vehicle_id', 'selected_at'], 'services_vehicle_selected_index');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [work_session_services] ADD CONSTRAINT [work_session_services_snapshot_check] CHECK ([selection_snapshot] IS NULL OR ISJSON([selection_snapshot]) = 1)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('work_session_services');
    }
};
