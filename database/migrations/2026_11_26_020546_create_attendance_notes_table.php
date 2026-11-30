<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_id')->constrained('work_sessions')->noActionOnDelete();
            $table->foreignId('author_user_id')->constrained('users')->noActionOnDelete();
            $table->enum('phase', ['general', 'departure', 'return'])->default('general');
            $table->text('body')->comment('Optional Driver explanation, for example waiting for a late User');
            $table->dateTime('created_at', 6);
            $table->index(['work_session_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_notes');
    }
};
