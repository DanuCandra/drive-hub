<?php

namespace Tests\Feature;

use App\Models\ServiceStandard;
use App\Models\WorkSessionService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RemoveLocationMasterMigrationTest extends TestCase
{
    use DatabaseMigrations;

    public function test_upgrade_removes_location_storage_and_periods_without_losing_attendance_snapshots(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $service = WorkSessionService::factory()->create();
        $snapshot = $service->getAttributes();
        $migration = require database_path('migrations/2026_11_23_221846_remove_location_master_and_standard_validity_dates.php');
        Schema::withoutForeignKeyConstraints(fn () => $migration->down());
        $this->assertTrue(Schema::hasTable('locations'));
        $location = DB::table('locations')->insertGetId(['code' => 'OLD-AST', 'name' => 'AST', 'type' => 'AST', 'is_active' => true]);
        DB::table('passengers')->where('id', $service->passenger_id)->update(['pickup_location_id' => $location]);
        DB::table('work_session_services')->where('id', $service->id)->update(['origin_location_id' => $location, 'destination_location_id' => $location, 'passenger_location_id' => $location]);
        DB::table('service_standards')->where('id', $service->service_standard_id)->update([
            'ast_location_id' => $location, 'effective_from' => '2000-01-01', 'effective_until' => null,
        ]);
        $future = ServiceStandard::factory()->create(['passenger_id' => $service->passenger_id, 'version' => 2]);
        DB::table('service_standards')->where('id', $future->id)->update(['effective_from' => '2099-01-01']);

        Schema::withoutForeignKeyConstraints(fn () => $migration->up());

        $this->assertFalse(Schema::hasTable('locations'));
        foreach (['passengers' => ['pickup_location_id'], 'service_standards' => ['ast_location_id', 'effective_from', 'effective_until'],
            'work_session_services' => ['origin_location_id', 'destination_location_id', 'passenger_location_id']] as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertFalse(Schema::hasColumn($table, $column), $table.'.'.$column);
            }
        }
        $after = $service->fresh()->getAttributes();
        ksort($snapshot);
        ksort($after);
        $this->assertSame($snapshot, $after);
        $this->assertDatabaseHas('service_standards', ['id' => $service->service_standard_id, 'is_active' => true]);
        $this->assertFalse($future->fresh()->is_active);
        $this->assertDatabaseCount('work_session_services', 1);
    }
}
