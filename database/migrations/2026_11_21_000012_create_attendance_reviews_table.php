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
        Schema::create('attendance_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_id')->constrained()->noActionOnDelete();
            $table->foreignId('reviewed_by_user_id')->constrained('users')->noActionOnDelete();
            $table->string('action', 32)->comment('verified, reopened, or commented; no automatic approval policy');
            $table->string('previous_status', 32);
            $table->string('new_status', 32);
            $table->text('reason');
            $table->dateTime('reviewed_at', 6);

            $table->index(['work_session_id', 'reviewed_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_reviews');
    }
};
