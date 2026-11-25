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
        Schema::table('service_confirmations', function (Blueprint $table): void {
            $table->foreignId('sync_event_id')->nullable()->constrained('sync_events')->noActionOnDelete();
        });

        if (Schema::getConnection()->getDriverName() === 'sqlsrv') {
            Schema::getConnection()->statement(
                'CREATE UNIQUE INDEX [service_confirmations_sync_event_unique] ON [service_confirmations] ([sync_event_id]) WHERE [sync_event_id] IS NOT NULL'
            );
        } else {
            Schema::table('service_confirmations', function (Blueprint $table): void {
                $table->unique('sync_event_id', 'service_confirmations_sync_event_unique');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('service_confirmations', function (Blueprint $table): void {
            $table->dropUnique('service_confirmations_sync_event_unique');
            $table->dropConstrainedForeignId('sync_event_id');
        });
    }
};
