<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array TABLES = [
        'locations', 'vehicles', 'drivers', 'passengers', 'service_standards',
        'work_sessions', 'work_session_services', 'schedule_change_requests',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'sqlsrv') {
            return;
        }

        foreach (self::TABLES as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dateTime('created_at', 6)->nullable()->change();
                $table->dateTime('updated_at', 6)->nullable()->change();
            });
        }
    }

    /**
     * Retain widened precision on rollback so recorded microseconds are not truncated.
     * A precision-reducing change requires a separately reviewed forward migration.
     */
    public function down(): void {}
};
