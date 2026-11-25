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
        Schema::create('schedule_change_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('passenger_id')->constrained()->noActionOnDelete();
            $table->foreignId('requested_by_user_id')->constrained('users')->noActionOnDelete();
            $table->date('service_date');
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->foreignId('service_standard_id')->nullable()->constrained()->noActionOnDelete();
            $table->unsignedInteger('standard_version')->nullable();
            $table->dateTime('reference_pickup_at', 6)->comment('UTC snapshot of the original schedule');
            $table->dateTime('requested_pickup_at', 6)->comment('UTC requested schedule; does not replace actual confirmation time');
            $table->text('reason');
            $table->string('status', 32)->default('pending');
            $table->dateTime('requested_at', 6);
            $table->foreignId('cancelled_by_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->dateTime('cancelled_at', 6)->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->dateTime('reviewed_at', 6)->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index(['passenger_id', 'service_date', 'status'], 'schedule_requests_passenger_date_status_index');
            $table->index(['status', 'service_date'], 'schedule_requests_status_date_index');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [schedule_change_requests] ADD CONSTRAINT [schedule_requests_version_nonnegative_check] CHECK ([standard_version] IS NULL OR [standard_version] >= 0)'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('schedule_change_requests');
    }
};
