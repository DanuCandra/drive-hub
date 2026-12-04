<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150);
            $table->enum('type', ['AST', 'MESS']);
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedInteger('radius_meters');
            $table->timestamps(6);
        });

        Schema::create('vehicles', function (Blueprint $table): void {
            $table->id();
            $table->string('plate_number', 20)->unique();
            $table->string('brand', 80);
            $table->string('model', 100);
            $table->timestamps(6);
        });

        Schema::create('drivers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->noActionOnDelete();
            $table->foreignId('default_vehicle_id')->nullable()->constrained('vehicles')->noActionOnDelete();
            $table->timestamps(6);
        });

        Schema::create('passengers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->noActionOnDelete();
            $table->foreignId('default_driver_id')->nullable()->index()->constrained('drivers')->noActionOnDelete();
            $table->foreignId('mess_location_id')->nullable()->constrained('locations')->noActionOnDelete();
            $table->timestamps(6);
        });

        $connection = Schema::getConnection();
        if ($connection->getDriverName() === 'sqlsrv') {
            $connection->statement(
                'ALTER TABLE [locations] ADD CONSTRAINT [locations_geofence_check] CHECK ([latitude] BETWEEN -90 AND 90 AND [longitude] BETWEEN -180 AND 180 AND [radius_meters] > 0)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('passengers');
        Schema::dropIfExists('drivers');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('locations');
    }
};
