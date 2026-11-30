<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table): void {
            $table->id();
            $table->string('plate_number', 20)->unique();
            $table->string('brand', 80);
            $table->string('model', 100);
            $table->timestamps(6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
