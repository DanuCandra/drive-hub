<?php

use Carbon\CarbonImmutable;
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
        $today = CarbonImmutable::today('Asia/Jakarta')->toDateString();
        $connection = Schema::getConnection();
        $current = $connection->table('service_standards')->where('is_active', true)
            ->whereDate('effective_from', '<=', $today)
            ->where(fn ($period) => $period->whereNull('effective_until')->orWhereDate('effective_until', '>=', $today))
            ->orderByDesc('version')->get()->unique(fn ($row) => $row->passenger_id.':'.$row->origin_type)->pluck('id');
        $connection->table('service_standards')->update(['is_active' => false]);
        $connection->table('service_standards')->whereIn('id', $current)->update(['is_active' => true]);
        Schema::table('passengers', function (Blueprint $table): void {
            $table->dropIndex('passengers_origin_location_index');
            $table->dropConstrainedForeignId('pickup_location_id');
            $table->index('default_origin_type', 'passengers_origin_index');
        });
        Schema::table('service_standards', function (Blueprint $table): void {
            $table->dropIndex('service_standards_effective_index');
            $table->dropConstrainedForeignId('ast_location_id');
            $table->dropColumn(['effective_from', 'effective_until']);
            $table->index(['passenger_id', 'origin_type', 'is_active'], 'service_standards_active_index');
        });
        Schema::table('work_session_services', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('origin_location_id');
            $table->dropConstrainedForeignId('destination_location_id');
            $table->dropConstrainedForeignId('passenger_location_id');
        });
        Schema::drop('locations');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        /** Removed location records and validity values cannot be recovered by rollback. */
        $original = require __DIR__.'/2026_11_21_000001_create_locations_table.php';
        $original->up();
        Schema::table('passengers', function (Blueprint $table): void {
            $table->dropIndex('passengers_origin_index');
            $table->foreignId('pickup_location_id')->nullable()->constrained('locations')->noActionOnDelete();
            $table->index(['default_origin_type', 'pickup_location_id'], 'passengers_origin_location_index');
        });
        Schema::table('service_standards', function (Blueprint $table): void {
            $table->dropIndex('service_standards_active_index');
            $table->foreignId('ast_location_id')->nullable()->constrained('locations')->noActionOnDelete();
            $table->date('effective_from')->default('1970-01-01');
            $table->date('effective_until')->nullable();
            $table->index(['passenger_id', 'origin_type', 'effective_from'], 'service_standards_effective_index');
        });
        Schema::table('work_session_services', function (Blueprint $table): void {
            foreach (['origin_location_id', 'destination_location_id', 'passenger_location_id'] as $column) {
                $table->foreignId($column)->nullable()->constrained('locations')->noActionOnDelete();
            }
        });
    }
};
