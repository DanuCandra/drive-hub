<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drivers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->noActionOnDelete();
            $table->foreignId('default_vehicle_id')->nullable()->constrained('vehicles')->noActionOnDelete();
            $table->timestamps(6);
            $table->unique('user_id');
            $table->index('default_vehicle_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drivers');
    }
};
