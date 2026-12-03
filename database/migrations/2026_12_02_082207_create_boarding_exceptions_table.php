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
        Schema::create('boarding_exceptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_service_id')->unique()->constrained('work_session_services')->noActionOnDelete();
            $table->foreignId('approved_by_user_id')->constrained('users')->noActionOnDelete();
            $table->string('reason', 1000);
            $table->dateTime('approved_at', 6);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('boarding_exceptions');
    }
};
