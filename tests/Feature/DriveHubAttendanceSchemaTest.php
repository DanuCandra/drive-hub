<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DriveHubAttendanceSchemaTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    public function test_an_open_session_blocks_another_clock_in_until_it_closes_across_midnight(): void
    {
        $driver = $this->driver();
        $open = $this->createWorkSession($driver);
        $next = [
            'driver_id' => $driver, 'service_date' => '2026-12-05',
            'recognized_start_at' => '2026-12-04 23:00:00.000000',
        ];

        try {
            DB::table('work_sessions')->insert($next);
            $this->fail('A second open session was accepted.');
        } catch (UniqueConstraintViolationException) {
            $this->assertDatabaseCount('work_sessions', 1);
        }

        DB::table('work_sessions')->where('id', $open)->update([
            'recognized_end_at' => '2026-12-04 17:30:00.000000',
            'recognized_duration_minutes' => 570,
        ]);
        DB::table('work_sessions')->insert($next);

        $this->assertDatabaseHas('work_sessions', ['id' => $open, 'service_date' => '2026-12-04', 'recognized_duration_minutes' => 570]);
        $this->assertDatabaseHas('work_sessions', $next);
    }

    public function test_a_new_return_assignment_keeps_the_previous_choice_without_two_current_recipients(): void
    {
        $driver = $this->driver();
        $session = $this->createWorkSession($driver);
        $previous = DB::table('return_assignments')->insertGetId($this->assignment($driver, $session, '00000000-0000-4000-8000-000000000001'));
        $passenger = DB::table('passengers')->insertGetId(['user_id' => User::factory()->passenger()->create()->id]);
        $replacement = [
            'destination_type' => 'MESS', 'passenger_id' => $passenger, 'selected_at' => '2026-12-04 10:00:00.000000',
        ] + $this->assignment($driver, $session, '00000000-0000-4000-8000-000000000002');

        try {
            DB::table('return_assignments')->insert($replacement);
            $this->fail('A second current return assignment was accepted.');
        } catch (UniqueConstraintViolationException) {
            $this->assertDatabaseCount('return_assignments', 1);
        }

        DB::transaction(function () use ($previous, $replacement): void {
            DB::table('return_assignments')->where('id', $previous)->update(['superseded_at' => $replacement['selected_at']]);
            DB::table('return_assignments')->insert($replacement);
        });

        $this->assertDatabaseHas('return_assignments', ['id' => $previous, 'destination_type' => 'AST', 'superseded_at' => $replacement['selected_at']]);
        $this->assertSame($passenger, DB::table('return_assignments')->where('work_session_id', $session)->whereNull('superseded_at')->sole()->passenger_id);
    }

    public function test_clock_out_cannot_reference_a_return_assignment_from_a_different_session(): void
    {
        $driver = $this->driver();
        $otherDriver = $this->driver();
        $session = $this->createWorkSession($driver);
        $otherSession = $this->createWorkSession($otherDriver);
        $assignment = DB::table('return_assignments')->insertGetId($this->assignment($otherDriver, $otherSession, '00000000-0000-4000-8000-000000000001'));
        $security = User::factory()->create(['role' => 'security']);
        $location = DB::table('locations')->insertGetId([
            'code' => 'AST2', 'name' => 'AST 2', 'type' => 'AST',
            'latitude' => -6.95, 'longitude' => 110.45, 'radius_meters' => 100,
        ]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('FOREIGN KEY constraint failed');

        DB::table('attendance_events')->insert([
            'work_session_id' => $session, 'return_assignment_id' => $assignment,
            'recorded_by_user_id' => $security->id, 'actor_role' => 'security',
            'event_type' => 'clock_out', 'location_source' => 'master',
            'location_id' => $location, 'location_name' => 'AST 2', 'location_type' => 'AST',
            'latitude' => -6.95, 'longitude' => 110.45,
            'idempotency_key' => '00000000-0000-4000-8000-000000000002',
            'recorded_at' => '2026-12-04 11:20:00.000000',
            'received_at' => '2026-12-04 11:20:00.000000',
            'created_at' => '2026-12-04 11:20:00.000000',
        ]);
    }

    public function test_schema_supports_report_settings_without_creating_sample_attendance(): void
    {
        $this->assertDatabaseCount('work_sessions', 0);
        $this->assertDatabaseHas('smtp_settings', ['id' => 1, 'host' => null, 'encrypted_password' => null]);
        $this->assertTrue(Schema::hasColumns('report_schedules', ['send_on_date', 'period_from_month', 'period_to_month', 'send_time_version']));
        $this->assertFalse(Schema::hasTable('service_standards'));
        $this->assertFalse(Schema::hasTable('early_attendance_requests'));
        $this->assertFalse(Schema::hasTable('boarding_exceptions'));
        $this->assertFalse(Schema::hasColumns('locations', ['clock_in_window_minutes']));
    }

    private function driver(): int
    {
        $actor = User::factory()->driver()->create();

        return (int) DB::table('drivers')->insertGetId(['user_id' => $actor->id]);
    }

    private function createWorkSession(int $driver): int
    {
        return (int) DB::table('work_sessions')->insertGetId([
            'driver_id' => $driver, 'service_date' => '2026-12-04',
            'recognized_start_at' => '2026-12-04 08:00:00.000000',
        ]);
    }

    /** @return array<string, int|string> */
    private function assignment(int $driver, int $session, string $key): array
    {
        $vehicle = DB::table('vehicles')->insertGetId([
            'plate_number' => 'H '.substr($key, -4).' SS', 'brand' => 'Toyota', 'model' => 'Innova',
        ]);

        return [
            'work_session_id' => $session, 'destination_type' => 'AST',
            'selected_by_user_id' => (int) DB::table('drivers')->where('id', $driver)->value('user_id'),
            'vehicle_id' => (int) $vehicle, 'idempotency_key' => $key,
            'selected_at' => '2026-12-04 09:30:00.000000',
            'selection_snapshot' => '{"vehicle":"Innova"}',
        ];
    }
}
