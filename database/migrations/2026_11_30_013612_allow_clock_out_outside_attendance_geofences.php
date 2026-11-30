<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('ALTER TABLE [attendance_events] DROP CONSTRAINT [attendance_events_geofence_check]');
        }
        Schema::table('attendance_events', function (Blueprint $table): void {
            $table->unsignedBigInteger('location_id')->nullable()->change();
            $table->decimal('distance_meters', 12, 2)->nullable()->change();
            $table->unsignedInteger('radius_meters_snapshot')->nullable()->change();
        });
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement("ALTER TABLE [attendance_events] ADD CONSTRAINT [attendance_events_geofence_check] CHECK ([latitude] BETWEEN -90 AND 90 AND [longitude] BETWEEN -180 AND 180 AND [accuracy_meters] >= 0 AND ([distance_meters] IS NULL OR [distance_meters] >= 0) AND ([radius_meters_snapshot] IS NULL OR [radius_meters_snapshot] > 0) AND ([event_type] = 'clock_out' OR ([location_id] IS NOT NULL AND [distance_meters] IS NOT NULL AND [radius_meters_snapshot] IS NOT NULL AND [distance_meters] <= [radius_meters_snapshot])))");
        }
    }

    public function down(): void
    {
        if (DB::table('attendance_events')->whereNull('location_id')->orWhereNull('distance_meters')->orWhereNull('radius_meters_snapshot')->orWhereColumn('distance_meters', '>', 'radius_meters_snapshot')->exists()) {
            throw new RuntimeException('Rollback ditolak: bukti Absen Pulang di luar radius harus tetap disimpan.');
        }
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('ALTER TABLE [attendance_events] DROP CONSTRAINT [attendance_events_geofence_check]');
        }
        Schema::table('attendance_events', function (Blueprint $table): void {
            $table->unsignedBigInteger('location_id')->nullable(false)->change();
            $table->decimal('distance_meters', 12, 2)->nullable(false)->change();
            $table->unsignedInteger('radius_meters_snapshot')->nullable(false)->change();
        });
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('ALTER TABLE [attendance_events] ADD CONSTRAINT [attendance_events_geofence_check] CHECK ([latitude] BETWEEN -90 AND 90 AND [longitude] BETWEEN -180 AND 180 AND [accuracy_meters] >= 0 AND [distance_meters] >= 0 AND [radius_meters_snapshot] > 0 AND [distance_meters] <= [radius_meters_snapshot])');
        }
    }
};
