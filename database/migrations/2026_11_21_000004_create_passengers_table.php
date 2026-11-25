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
        Schema::create('passengers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->noActionOnDelete();
            $table->foreignId('default_driver_id')->nullable()->constrained('drivers')->noActionOnDelete();
            $table->string('default_origin_type', 4)->nullable()->comment('AST or MESS; used to filter the served User list');
            $table->foreignId('pickup_location_id')->nullable()->constrained('locations')->noActionOnDelete();
            $table->timestamps();

            $table->index(['default_origin_type', 'pickup_location_id'], 'passengers_origin_location_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('passengers');
    }
};
