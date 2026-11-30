<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_standards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('passenger_id')->constrained('passengers')->noActionOnDelete();
            $table->foreignId('return_location_id')->constrained('locations')->noActionOnDelete();
            $table->unsignedInteger('return_minutes')->comment('User drop-off to the actual clock-out location; zero is valid for the same MESS');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->timestamps(6);
            $table->unique(['passenger_id', 'return_location_id'], 'standards_passenger_return_unique');
            $table->index('return_location_id');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [service_standards] ADD CONSTRAINT [service_standards_duration_check] CHECK ([return_minutes] >= 0)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('service_standards');
    }
};
