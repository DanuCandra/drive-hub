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
        Schema::create('work_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('driver_id')->constrained()->noActionOnDelete();
            $table->date('service_date')->comment('Local service date; the session may end on the following date');
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->string('status', 32)->default('pending_departure');
            $table->string('review_status', 32)->default('unreviewed');
            $table->foreignId('created_by_user_id')->constrained('users')->noActionOnDelete();
            $table->string('formula_version', 32)->nullable();
            $table->dateTime('calculated_start_at', 6)->nullable()->comment('UTC; computed from actual User boarding and the departure snapshot');
            $table->dateTime('calculated_end_at', 6)->nullable()->comment('UTC; computed using the return destination and return User snapshot');
            $table->unsignedInteger('calculated_duration_minutes')->nullable();
            $table->dateTime('calculated_at', 6)->nullable();
            $table->dateTime('recognized_start_at', 6)->nullable()->comment('UTC; corrections never replace the calculated or raw timestamps');
            $table->dateTime('recognized_end_at', 6)->nullable();
            $table->unsignedInteger('recognized_duration_minutes')->nullable();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();

            $table->unique(['driver_id', 'service_date']);
            $table->index('service_date');
            $table->index(['review_status', 'service_date'], 'work_sessions_review_date_index');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [work_sessions] ADD CONSTRAINT [work_sessions_nonnegative_check] CHECK ([lock_version] >= 0 AND ([calculated_duration_minutes] IS NULL OR [calculated_duration_minutes] >= 0) AND ([recognized_duration_minutes] IS NULL OR [recognized_duration_minutes] >= 0))'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('work_sessions');
    }
};
