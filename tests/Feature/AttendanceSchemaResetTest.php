<?php

namespace Tests\Feature;

use App\Models\Driver;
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

    public function test_only_accounts_store_an_active_status_and_only_passengers_store_their_default_driver(): void
    {
        $this->assertTrue(Schema::hasColumns('users', ['is_active']));
        $this->assertTrue(Schema::hasColumns('passengers', ['default_driver_id']));
        $this->assertFalse(Schema::hasColumn('drivers', 'default_passenger_id'));
        foreach (['drivers', 'passengers', 'vehicles', 'locations'] as $table) {
            $this->assertFalse(Schema::hasColumn($table, 'is_active'));
        }
    }

    public function test_a_referenced_vehicle_cannot_be_deleted_with_its_driver(): void
    {
        $driver = Driver::factory()->create();

        $this->expectException(QueryException::class);

        DB::table('vehicles')->where('id', $driver->default_vehicle_id)->delete();
    }

    public function test_reports_keep_separate_files_and_delivery_snapshots_when_regenerated(): void
    {
        $recipient = DB::table('report_recipients')->insertGetId(['email' => 'ga@example.test', 'name' => 'GA']);
        $schedule = DB::table('report_schedules')->insertGetId(['code' => 'DAILY', 'name' => 'Laporan harian', 'frequency' => 'daily', 'send_time' => '07:00:00']);
        DB::table('report_schedule_recipients')->insert(['report_schedule_id' => $schedule, 'report_recipient_id' => $recipient]);
        $original = [
            'report_schedule_id' => $schedule, 'report_type' => 'daily', 'period_start' => '2026-11-25', 'period_end' => '2026-11-25',
            'snapshot_at' => '2026-11-26 00:00:00.000000', 'status' => 'generated', 'file_disk' => 'local', 'file_path' => 'reports/original.xlsx',
        ];
        $firstRun = DB::table('report_runs')->insertGetId([...$original, 'generation_key' => (string) Str::uuid()]);
        DB::table('report_deliveries')->insert([
            'report_run_id' => $firstRun, 'report_recipient_id' => $recipient, 'email' => 'ga@example.test',
            'status' => 'sent', 'sent_at' => '2026-11-26 00:01:00.000000',
        ]);
        DB::table('report_recipients')->where('id', $recipient)->update(['email' => 'new-ga@example.test']);
        DB::table('report_runs')->insert([...$original, 'generation_key' => (string) Str::uuid(), 'file_path' => 'reports/revised.xlsx', 'snapshot_at' => '2026-11-26 02:00:00.000000']);

        $this->assertDatabaseCount('report_runs', 2);
        $this->assertDatabaseHas('report_runs', ['id' => $firstRun, 'file_path' => 'reports/original.xlsx']);
        $this->assertDatabaseHas('report_deliveries', ['report_run_id' => $firstRun, 'email' => 'ga@example.test', 'status' => 'sent']);
        $this->assertDatabaseHas('report_schedules', ['id' => $schedule, 'is_enabled' => false]);
    }
}
