<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_schedules', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 150);
            $table->enum('frequency', ['daily', 'monthly']);
            $table->time('send_time');
            $table->unsignedTinyInteger('day_of_month')->nullable()->comment('Monthly delivery day; the report covers the previous month');
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->boolean('is_enabled')->default(false)->comment('Report delivery setting, not a master-data active status');
            $table->dateTime('last_dispatched_at', 6)->nullable();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->foreignId('updated_by_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->timestamps(6);
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [report_schedules] ADD CONSTRAINT [report_schedules_monthly_day_check] CHECK (([frequency] = \'daily\' AND [day_of_month] IS NULL) OR ([frequency] = \'monthly\' AND [day_of_month] BETWEEN 1 AND 31 AND [day_of_month] IS NOT NULL))'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('report_schedules');
    }
};
