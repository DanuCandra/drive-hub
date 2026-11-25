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
        Schema::create('drivers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->noActionOnDelete();
            $table->foreignId('default_vehicle_id')->nullable()->constrained('vehicles')->noActionOnDelete();
            $table->string('default_origin_type', 4)->nullable()->comment('AST or MESS; MESS location comes from the selected User');
            $table->string('default_return_destination_type', 4)->nullable()->comment('AST or MESS, independent of the morning origin');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('drivers');
    }
};
