<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class AttendanceSchemaResetTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_accounts_can_log_in_by_a_unique_nik_without_an_email(): void
    {
        $first = User::factory()->driver()->create(['nik' => '000001', 'email' => null]);
        User::factory()->passenger()->create(['nik' => '000002', 'email' => null]);

        $this->postJson('/api/v1/auth/login', ['nik' => '000001', 'password' => 'password'])->assertOk();

        $this->assertAuthenticatedAs($first);
        $this->assertSame('000001', $first->fresh()->nik);
        $this->assertDatabaseCount('users', 2);
        $this->expectException(QueryException::class);
        User::factory()->create(['nik' => '000001', 'email' => null]);
    }

    public function test_passengers_share_one_default_driver_source_and_no_profiles_store_active_flags(): void
    {
        $context = $this->createContext();
        $anotherUser = User::factory()->passenger()->create();

        DB::table('passengers')->insert([
            'user_id' => $anotherUser->id,
            'default_driver_id' => $context['driver_id'],
            'default_origin_type' => 'MESS',
            'mess_location_id' => $context['mess_id'],
        ]);

        $this->assertSame(2, DB::table('passengers')->where('default_driver_id', $context['driver_id'])->count());
        $this->assertFalse(Schema::hasColumn('drivers', 'default_passenger_id'));
        foreach (['drivers', 'passengers', 'vehicles', 'locations', 'service_standards'] as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'is_active'));
        }
        $this->assertTrue(Schema::hasColumn('service_standards', 'outbound_minutes'));
        $this->assertFalse(Schema::hasColumn('service_standards', 'return_location_id'));
        $this->assertFalse(Schema::hasColumn('service_standards', 'effective_from'));
    }

    public function test_clock_out_can_use_another_location_and_corrections_preserve_raw_events(): void
    {
        $context = $this->createContext();
        $morningId = $this->recordAttendance($context, 'clock_in', $context['ast_id'], '2026-11-26 22:45:00.000000');
        $eveningId = $this->recordAttendance($context, 'clock_out', $context['mess_id'], '2026-11-27 10:00:00.000000');
        DB::table('service_standards')->insert([
            'passenger_id' => $context['passenger_id'], 'outbound_minutes' => 25, 'return_minutes' => 30,
        ]);

        DB::transaction(function () use ($context): void {
            DB::table('attendance_revisions')->insert([
                'work_session_id' => $context['session_id'], 'revised_by_user_id' => $context['staff_id'], 'revision_number' => 1,
                'before_start_at' => '2026-11-26 22:45:00.000000', 'after_start_at' => '2026-11-26 22:30:00.000000',
                'after_end_at' => '2026-11-27 10:00:00.000000', 'after_duration_minutes' => 690,
                'revised_at' => '2026-11-28 01:00:00.000000',
            ]);
            DB::table('work_sessions')->where('id', $context['session_id'])->update([
                'recognized_start_at' => '2026-11-26 22:30:00.000000',
                'recognized_end_at' => '2026-11-27 10:00:00.000000', 'recognized_duration_minutes' => 690,
            ]);
        });

        $this->assertDatabaseHas('attendance_events', ['id' => $morningId, 'location_id' => $context['ast_id'], 'recorded_at' => '2026-11-26 22:45:00.000000']);
        $this->assertDatabaseHas('attendance_events', ['id' => $eveningId, 'location_id' => $context['mess_id']]);
        $this->assertDatabaseHas('work_sessions', ['id' => $context['session_id'], 'service_date' => '2026-11-27', 'recognized_duration_minutes' => 690]);
        $this->assertDatabaseHas('attendance_revisions', ['work_session_id' => $context['session_id'], 'notes' => null]);
        $this->assertSame(30, DB::table('service_standards')->where('passenger_id', $context['passenger_id'])->value('return_minutes'));
    }

    public function test_a_second_clock_in_cannot_duplicate_the_same_session(): void
    {
        $context = $this->createContext();
        $this->recordAttendance($context, 'clock_in', $context['ast_id'], '2026-11-26 22:30:00.000000');

        $this->expectException(QueryException::class);

        $this->recordAttendance($context, 'clock_in', $context['mess_id'], '2026-11-26 22:31:00.000000');
    }

    public function test_driver_departure_and_user_confirmation_store_distinct_gps_evidence(): void
    {
        $context = $this->createContext();
        $serviceId = DB::table('work_session_services')->insertGetId([
            'work_session_id' => $context['session_id'], 'phase' => 'departure', 'passenger_id' => $context['passenger_id'],
            'vehicle_id' => $context['vehicle_id'], 'origin_type' => 'AST', 'selected_by_user_id' => $context['driver_user_id'],
            'selected_at' => '2026-11-26 22:35:00.000000',
        ]);
        $passengerUserId = DB::table('passengers')->where('id', $context['passenger_id'])->value('user_id');

        foreach ([['drive_in', $context['driver_user_id'], '2026-11-26 22:35:00.000000', -6.9], ['user_boarded', $passengerUserId, '2026-11-26 23:05:00.000000', -6.91]] as [$type, $actorId, $time, $latitude]) {
            DB::table('service_events')->insert([
                'work_session_service_id' => $serviceId, 'recorded_by_user_id' => $actorId, 'event_type' => $type,
                'idempotency_key' => (string) Str::uuid(), 'recorded_at' => $time, 'received_at' => $time, 'created_at' => $time,
                'latitude' => $latitude, 'longitude' => 110.4, 'accuracy_meters' => 5, 'location_captured_at' => $time,
            ]);
        }

        $this->assertDatabaseHas('service_events', ['event_type' => 'drive_in', 'recorded_by_user_id' => $context['driver_user_id'], 'latitude' => -6.9]);
        $this->assertDatabaseHas('service_events', ['event_type' => 'user_boarded', 'recorded_by_user_id' => $passengerUserId, 'latitude' => -6.91]);
        $this->assertDatabaseMissing('service_events', ['event_type' => 'user_dropped_off']);
        $this->assertDatabaseHas('work_sessions', ['id' => $context['session_id'], 'recognized_start_at' => null, 'review_status' => 'clear']);
    }

    public function test_early_attendance_is_pending_until_a_separate_staff_decision_is_recorded(): void
    {
        $context = $this->createContext();
        $eventId = $this->recordAttendance($context, 'clock_in', $context['ast_id'], '2026-11-26 22:00:00.000000');

        DB::table('early_attendance_requests')->insert([
            'work_session_id' => $context['session_id'], 'attendance_event_id' => $eventId,
            'requested_by_user_id' => $context['driver_user_id'], 'requested_start_at' => '2026-11-26 22:00:00.000000',
            'requested_at' => '2026-11-26 22:00:00.000000',
        ]);

        $this->assertDatabaseHas('early_attendance_requests', ['work_session_id' => $context['session_id'], 'status' => 'pending', 'approved_start_at' => null, 'reviewed_by_user_id' => null]);
        $this->assertDatabaseHas('attendance_events', ['id' => $eventId, 'recorded_at' => '2026-11-26 22:00:00.000000']);
        $this->assertDatabaseCount('attendance_revisions', 0);
    }

    public function test_sync_event_ids_are_unique_across_retries(): void
    {
        $context = $this->createContext();
        $row = [
            'actor_user_id' => $context['driver_user_id'], 'client_event_id' => (string) Str::uuid(), 'device_id' => (string) Str::uuid(),
            'client_session_id' => (string) Str::uuid(), 'work_session_id' => $context['session_id'], 'event_type' => 'clock_in',
            'client_recorded_at' => '2026-11-26 22:30:00.000000', 'received_at' => '2026-11-27 00:00:00.000000',
            'payload' => '{"recorded_offline":true}', 'payload_hash' => hash('sha256', '{"recorded_offline":true}'),
        ];
        DB::table('sync_events')->insert($row);

        $this->expectException(QueryException::class);

        DB::table('sync_events')->insert($row);
    }

    public function test_a_referenced_vehicle_cannot_be_deleted_with_its_driver(): void
    {
        $context = $this->createContext();

        $this->expectException(QueryException::class);

        DB::table('vehicles')->where('id', $context['vehicle_id'])->delete();
    }

    public function test_reports_keep_separate_files_and_delivery_snapshots_when_regenerated(): void
    {
        $recipientId = DB::table('report_recipients')->insertGetId(['email' => 'ga@example.test', 'name' => 'GA']);
        $scheduleId = DB::table('report_schedules')->insertGetId(['code' => 'DAILY', 'name' => 'Laporan harian', 'frequency' => 'daily', 'send_time' => '07:00:00']);
        DB::table('report_schedule_recipients')->insert(['report_schedule_id' => $scheduleId, 'report_recipient_id' => $recipientId]);
        $original = [
            'report_schedule_id' => $scheduleId, 'report_type' => 'daily', 'period_start' => '2026-11-25', 'period_end' => '2026-11-25',
            'snapshot_at' => '2026-11-26 00:00:00.000000', 'status' => 'generated', 'file_disk' => 'local', 'file_path' => 'reports/original.xlsx',
        ];
        $firstRunId = DB::table('report_runs')->insertGetId([...$original, 'generation_key' => (string) Str::uuid()]);
        DB::table('report_deliveries')->insert([
            'report_run_id' => $firstRunId, 'report_recipient_id' => $recipientId, 'email' => 'ga@example.test',
            'status' => 'sent', 'sent_at' => '2026-11-26 00:01:00.000000',
        ]);

        DB::table('report_recipients')->where('id', $recipientId)->update(['email' => 'new-ga@example.test']);
        DB::table('report_runs')->insert([...$original, 'generation_key' => (string) Str::uuid(), 'file_path' => 'reports/revised.xlsx', 'snapshot_at' => '2026-11-26 02:00:00.000000']);

        $this->assertDatabaseCount('report_runs', 2);
        $this->assertDatabaseHas('report_runs', ['id' => $firstRunId, 'file_path' => 'reports/original.xlsx']);
        $this->assertDatabaseHas('report_deliveries', ['report_run_id' => $firstRunId, 'email' => 'ga@example.test', 'status' => 'sent']);
        $this->assertDatabaseHas('report_schedules', ['id' => $scheduleId, 'is_enabled' => false]);
    }

    /** @return array{driver_id: int, driver_user_id: int, passenger_id: int, staff_id: int, vehicle_id: int, ast_id: int, mess_id: int, session_id: int} */
    private function createContext(): array
    {
        $driverUser = User::factory()->driver()->create();
        $passengerUser = User::factory()->passenger()->create();
        $staff = User::factory()->create(['role' => 'it']);
        $vehicleId = DB::table('vehicles')->insertGetId(['plate_number' => 'H 1000 AST', 'brand' => 'Toyota', 'model' => 'Innova']);
        $driverId = DB::table('drivers')->insertGetId(['user_id' => $driverUser->id, 'default_vehicle_id' => $vehicleId]);
        $astId = DB::table('locations')->insertGetId(['code' => 'AST1', 'name' => 'AST 1', 'type' => 'AST', 'latitude' => -6.9, 'longitude' => 110.4, 'radius_meters' => 100, 'clock_in_time' => '05:30:00']);
        $messId = DB::table('locations')->insertGetId(['code' => 'MESS1', 'name' => 'MESS Management', 'type' => 'MESS', 'latitude' => -6.91, 'longitude' => 110.41, 'radius_meters' => 75, 'clock_in_time' => '06:00:00']);
        $passengerId = DB::table('passengers')->insertGetId(['user_id' => $passengerUser->id, 'default_driver_id' => $driverId]);
        $sessionId = DB::table('work_sessions')->insertGetId(['driver_id' => $driverId, 'service_date' => '2026-11-27', 'created_by_user_id' => $driverUser->id]);

        return ['driver_id' => $driverId, 'driver_user_id' => $driverUser->id, 'passenger_id' => $passengerId, 'staff_id' => $staff->id, 'vehicle_id' => $vehicleId, 'ast_id' => $astId, 'mess_id' => $messId, 'session_id' => $sessionId];
    }

    /** @param array{driver_user_id: int, session_id: int} $context */
    private function recordAttendance(array $context, string $type, int $locationId, string $recordedAt): int
    {
        return DB::table('attendance_events')->insertGetId([
            'work_session_id' => $context['session_id'], 'recorded_by_user_id' => $context['driver_user_id'],
            'event_type' => $type, 'location_id' => $locationId, 'idempotency_key' => (string) Str::uuid(),
            'recorded_at' => $recordedAt, 'received_at' => $recordedAt, 'created_at' => $recordedAt,
            'latitude' => -6.9, 'longitude' => 110.4, 'accuracy_meters' => 5, 'location_captured_at' => $recordedAt,
            'distance_meters' => 10, 'radius_meters_snapshot' => 100, 'location_snapshot' => '{"name":"Captured location"}',
        ]);
    }
}
