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
            DB::statement('ALTER TABLE [service_standards] DROP CONSTRAINT [service_standards_duration_check]');
        }
        Schema::table('service_standards', function (Blueprint $table): void {
            $table->unsignedInteger('outbound_minutes')->nullable();
            $table->unsignedInteger('return_minutes')->nullable()->change();
        });

        $locations = DB::table('locations')->pluck('type', 'id');
        $origins = DB::table('passengers')->pluck('default_origin_type', 'id');
        $groups = DB::table('service_standards')->orderBy('id')->get()->groupBy('passenger_id');
        foreach ($groups as $passengerId => $records) {
            $astRecords = $records->filter(fn (object $record): bool => $locations[$record->return_location_id] === 'AST');
            $durations = $astRecords->pluck('return_minutes')->unique();
            $retained = $origins[$passengerId] === 'AST' && $durations->count() === 1 ? $astRecords->first() : null;
            DB::table('audit_logs')->insert([
                'action' => 'master.standards.restructured',
                'subject_type' => 'App\\Models\\Passenger',
                'subject_id' => $passengerId,
                'before_values' => json_encode(['location_standards' => $records->all()], JSON_THROW_ON_ERROR),
                'after_values' => json_encode(['outbound_minutes' => null, 'return_minutes' => $retained?->return_minutes], JSON_THROW_ON_ERROR),
                'occurred_at' => now('UTC'),
            ]);
            $obsolete = DB::table('service_standards')->where('passenger_id', $passengerId);
            if ($retained) {
                $obsolete->where('id', '!=', $retained->id);
            }
            $obsolete->delete();
        }

        Schema::table('service_standards', function (Blueprint $table): void {
            $table->dropUnique('standards_passenger_return_unique');
            $table->dropIndex('service_standards_return_location_id_index');
            $table->dropForeign(['return_location_id']);
            $table->dropColumn('return_location_id');
            $table->unique('passenger_id');
        });
        if (DB::getDriverName() === 'sqlsrv') {
            DB::statement('ALTER TABLE [service_standards] ADD CONSTRAINT [service_standards_duration_check] CHECK (([return_minutes] IS NULL OR [return_minutes] >= 0) AND ([outbound_minutes] IS NULL OR [outbound_minutes] >= 0))');
        }
    }

    /** The location matrix is archived in audit logs; use a forward migration to change this model again. */
    public function down(): void
    {
        throw new RuntimeException('Revisi standar waktu tidak dapat dibatalkan otomatis. Gunakan migration lanjutan; data asal tersimpan pada audit.');
    }
};
