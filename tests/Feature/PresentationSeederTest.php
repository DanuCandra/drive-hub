<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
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
        $this->assertDatabaseCount('service_standards', 22);
        $this->assertDatabaseCount('role_permissions', 3);
        $this->assertFalse(Schema::hasTable('locations'));
        foreach (User::all() as $account) {
            $this->assertTrue(Hash::check('123', $account->password));
            $this->assertFalse($account->must_change_password);
        }
        foreach (Driver::with(['defaultVehicle', 'defaultPassenger.defaultDriver', 'defaultPassenger.serviceStandards'])->get() as $driver) {
            $this->assertNotNull($driver->defaultVehicle);
            $this->assertSame($driver->default_origin_type, $driver->default_return_destination_type);
            $this->assertSame($driver->default_origin_type, $driver->defaultPassenger->default_origin_type);
            $this->assertTrue($driver->defaultPassenger->defaultDriver->is($driver));
            $this->assertCount(1, $driver->defaultPassenger->serviceStandards);
        }
        foreach (['work_sessions', 'work_session_services', 'service_confirmations', 'attendance_notes',
            'attendance_revisions', 'attendance_reviews', 'schedule_change_requests', 'sync_events', 'audit_logs'] as $table) {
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
        $this->assertDatabaseCount('service_confirmations', 0);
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
