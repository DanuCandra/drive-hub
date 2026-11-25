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
        Schema::create('attendance_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_id')->constrained()->noActionOnDelete();
            $table->foreignId('author_user_id')->constrained('users')->noActionOnDelete();
            $table->string('phase', 16)->default('general')->comment('departure, return, or general');
            $table->text('body');
            $table->dateTime('created_at', 6);

            $table->index(['work_session_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attendance_notes');
    }
};
