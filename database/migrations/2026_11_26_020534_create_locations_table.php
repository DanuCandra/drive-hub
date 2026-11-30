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
            $table->time('clock_in_time')->comment('Local standard: AST 05:30, MESS 06:00; maintained by IT/GA');
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->timestamps(6);
            $table->index('type');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [locations] ADD CONSTRAINT [locations_coordinates_check] CHECK ([latitude] BETWEEN -90 AND 90 AND [longitude] BETWEEN -180 AND 180 AND [radius_meters] > 0)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('locations');
    }
};
