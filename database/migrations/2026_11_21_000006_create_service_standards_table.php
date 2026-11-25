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
        Schema::create('service_standards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('passenger_id')->constrained()->noActionOnDelete();
            $table->string('origin_type', 4)->comment('AST or MESS');
            $table->foreignId('ast_location_id')->nullable()->constrained('locations')->noActionOnDelete();
            $table->unsignedInteger('version');
            $table->time('pickup_time');
            $table->string('timezone', 64)->default('Asia/Jakarta');
            $table->unsignedInteger('outbound_minutes')->nullable()->comment('AST to User; null means not configured, not zero');
            $table->unsignedInteger('return_minutes')->nullable()->comment('User to AST; may differ from outbound_minutes');
            $table->date('effective_from');
            $table->date('effective_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->noActionOnDelete();
            $table->timestamps();

            $table->unique(['passenger_id', 'origin_type', 'version'], 'service_standards_passenger_origin_version_unique');
            $table->index(['passenger_id', 'origin_type', 'effective_from'], 'service_standards_effective_index');
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'ALTER TABLE [service_standards] ADD CONSTRAINT [service_standards_nonnegative_check] CHECK ([version] >= 0 AND ([outbound_minutes] IS NULL OR [outbound_minutes] >= 0) AND ([return_minutes] IS NULL OR [return_minutes] >= 0))'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_standards');
    }
};
