<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('early_attendance_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_id')->constrained('work_sessions')->noActionOnDelete();
            $table->foreignId('attendance_event_id')->constrained('attendance_events')->noActionOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->noActionOnDelete();
            $table->dateTime('requested_start_at', 6);
            $table->text('driver_note')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected', 'cancelled'])->default('pending');
            $table->dateTime('requested_at', 6);
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->dateTime('reviewed_at', 6)->nullable();
            $table->dateTime('approved_start_at', 6)->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps(6);
            $table->unique('work_session_id');
            $table->unique('attendance_event_id');
            $table->index(['status', 'requested_at'], 'early_requests_status_time_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('early_attendance_requests');
    }
};
