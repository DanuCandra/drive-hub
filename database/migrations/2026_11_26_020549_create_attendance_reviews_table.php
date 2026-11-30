<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_id')->constrained('work_sessions')->noActionOnDelete();
            $table->foreignId('reviewed_by_user_id')->constrained('users')->noActionOnDelete();
            $table->string('action', 40)->comment('For example accepted_as_reasonable, corrected, or reopened');
            $table->string('previous_status', 32);
            $table->string('new_status', 32);
            $table->text('notes')->nullable();
            $table->dateTime('reviewed_at', 6);
            $table->index(['work_session_id', 'reviewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_reviews');
    }
};
