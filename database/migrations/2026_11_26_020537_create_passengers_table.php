<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('passengers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->noActionOnDelete();
            $table->foreignId('default_driver_id')->nullable()->constrained('drivers')->noActionOnDelete();
            $table->enum('default_origin_type', ['AST', 'MESS'])->default('AST');
            $table->foreignId('mess_location_id')->nullable()->constrained('locations')->noActionOnDelete();
            $table->time('pickup_time')->nullable()->comment('Optional local pickup schedule; never substitutes actual attendance');
            $table->timestamps(6);
            $table->unique('user_id');
            $table->index('default_driver_id');
            $table->index(['default_origin_type', 'mess_location_id'], 'passengers_origin_mess_index');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [passengers] ADD CONSTRAINT [passengers_mess_location_check] CHECK ([default_origin_type] <> \'MESS\' OR [mess_location_id] IS NOT NULL)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('passengers');
    }
};
