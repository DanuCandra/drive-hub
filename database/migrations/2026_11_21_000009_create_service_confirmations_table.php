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
        Schema::create('service_confirmations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('work_session_service_id')->constrained()->noActionOnDelete();
            $table->foreignId('confirmed_by_user_id')->constrained('users')->noActionOnDelete();
            $table->string('confirmation_type', 20)->comment('BOARDED or DROPPED_OFF');
            $table->uuid('idempotency_key')->unique();
            $table->dateTime('confirmed_at', 6)->comment('UTC, authoritative timestamp of the original User confirmation');
            $table->dateTime('received_at', 6)->comment('UTC server receipt time');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('accuracy_meters', 10, 2)->nullable();
            $table->string('location_status', 32)->comment('available, unavailable, permission_denied, or other recorded acquisition result');
            $table->dateTime('location_captured_at', 6)->nullable();
            $table->text('location_note')->nullable();

            $table->unique(['work_session_service_id', 'confirmation_type'], 'service_confirmations_service_type_unique');
            $table->index(['confirmed_by_user_id', 'confirmed_at'], 'service_confirmations_actor_time_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_confirmations');
    }
};
