<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class PresentationSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-11-24 12:00:00 Asia/Jakarta');
    }

    public function test_seed_creates_complete_masters_without_any_operational_history(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSame('2026-11-24 12:00:00', now('Asia/Jakarta')->format('Y-m-d H:i:s'));
        $this->assertDatabaseCount('users', 39);
        $this->assertDatabaseCount('drivers', 15);
        $this->assertDatabaseCount('passengers', 22);
        $this->assertDatabaseCount('vehicles', 16);
        $this->assertDatabaseCount('service_standards', 14);
        $this->assertSame(0, DB::table('service_standards')->join('passengers', 'passengers.id', '=', 'service_standards.passenger_id')->where('default_origin_type', 'MESS')->count());
        $this->assertDatabaseCount('role_permissions', 21);
        $this->assertDatabaseCount('locations', 7);
        $this->assertDatabaseCount('report_schedules', 2);
        $this->assertDatabaseCount('report_recipients', 2);
        foreach (User::all() as $account) {
            $this->assertTrue(Hash::check('123', $account->password));
            $this->assertFalse($account->must_change_password);
        }
        foreach (DB::table('drivers')->get() as $driver) {
            $this->assertDatabaseHas('vehicles', ['id' => $driver->default_vehicle_id]);
            $this->assertTrue(DB::table('passengers')->where('default_driver_id', $driver->id)->exists());
        }
        $this->assertFalse(Schema::hasColumn('drivers', 'default_passenger_id'));
        $this->assertSame(0, DB::table('passengers')->where('default_origin_type', 'MESS')->whereNull('mess_location_id')->count());
        foreach (['work_sessions', 'work_session_services', 'attendance_events', 'service_events', 'attendance_notes',
            'attendance_revisions', 'attendance_reviews', 'early_attendance_requests', 'attendance_flags', 'sync_events', 'audit_logs', 'report_runs', 'report_deliveries'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_rerun_preserves_passwords_and_does_not_create_history(): void
    {
        $this->travelTo('2026-11-24 04:00:00 Asia/Jakarta');
        $this->seed(DatabaseSeeder::class);
        $account = User::where('nik', 'DRV001')->sole();
        $account->update(['password' => 'Changed123']);

        $this->seed(DatabaseSeeder::class);

        $this->assertTrue(Hash::check('Changed123', $account->fresh()->password));
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseCount('work_sessions', 0);
        $this->assertDatabaseCount('service_events', 0);
        $this->assertSame('2026-11-24 04:00:00', now('Asia/Jakarta')->format('Y-m-d H:i:s'));
    }

    public function test_default_seed_pipeline_refuses_production_before_writing(): void
    {
        $this->app->instance('env', 'production');

        try {
            (new DatabaseSeeder)->run();
            $this->fail('Presentation records must not be seeded in production.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('local or testing', $exception->getMessage());
        }
        $this->assertDatabaseCount('users', 0);
    }
}
