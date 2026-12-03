<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReturnAttendancePolicyTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_migration_moves_global_tolerance_to_existing_sites_and_archives_the_old_value(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $ast = Location::factory()->create(['type' => 'AST']);
        $mess = Location::factory()->create(['type' => 'MESS']);
        $migration = require database_path('migrations/2026_12_03_015422_move_return_tolerance_to_locations.php');
        $migration->down();
        $id = DB::table('attendance_policies')->insertGetId(['code' => 'DEFAULT', 'return_late_tolerance_minutes' => 0]);

        $migration->up();

        $this->assertFalse(Schema::hasColumn('attendance_policies', 'return_late_tolerance_minutes'));
        $this->assertDatabaseHas('attendance_policies', ['id' => $id, 'code' => 'DEFAULT']);
        $this->assertDatabaseHas('locations', ['id' => $ast->id, 'return_late_tolerance_minutes' => 0]);
        $this->assertDatabaseHas('locations', ['id' => $mess->id, 'return_late_tolerance_minutes' => 0]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance_policy.return_limit_moved', 'subject_id' => $id]);
    }

    public function test_global_policy_endpoint_is_retired(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/admin/return-policy')->assertNotFound();
        $this->putJson('/api/v1/admin/return-policy', ['return_late_tolerance_minutes' => 10])->assertNotFound();
    }
}
