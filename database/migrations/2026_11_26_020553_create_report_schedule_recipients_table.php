<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_schedule_recipients', function (Blueprint $table): void {
            $table->foreignId('report_schedule_id')->constrained('report_schedules')->noActionOnDelete();
            $table->foreignId('report_recipient_id')->constrained('report_recipients')->noActionOnDelete();
            $table->primary(['report_schedule_id', 'report_recipient_id'], 'report_schedule_recipient_primary');
            $table->index('report_recipient_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_schedule_recipients');
    }
};
