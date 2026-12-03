<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\User;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminAttendanceDetailTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
        $this->travelTo('2026-11-30 12:00:00 Asia/Jakarta');
    }

    private function seededRecord(string $nik): int
    {
        $this->seed(ScenarioSeeder::class);

        return (int) DB::table('work_sessions as w')->join('drivers as d', 'd.id', '=', 'w.driver_id')
            ->join('users as u', 'u.id', '=', 'd.user_id')->where('u.nik', $nik)->value('w.id');
    }

    public function test_detail_requires_an_active_admin_with_view_permission_before_record_lookup(): void
    {
        $url = '/api/v1/admin/attendance/999999';
        $this->getJson($url)->assertUnauthorized();
        foreach (['driver', 'user', 'ga'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->getJson($url)->assertForbidden();
            $this->get('/admin/'.($role === 'ga' ? 'ga' : 'it').'/attendance/999999')->assertForbidden();
        }
        $this->flushSession();
        $this->actingAs(User::factory()->it()->create(['is_active' => false]));
        $this->getJson($url)->assertUnauthorized();
    }

    public function test_missing_and_invalid_records_return_not_found_and_no_write_endpoint_is_added(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/admin/attendance/999999')->assertNotFound();
        $this->get('/admin/it/attendance/999999')->assertNotFound();
        $this->getJson('/api/v1/admin/attendance/not-a-number')->assertNotFound();
        $this->putJson('/api/v1/admin/attendance/999999', [])->assertMethodNotAllowed();
    }

    public function test_complete_detail_contains_six_distinct_events_and_separates_actual_and_recognized_time(): void
    {
        $id = $this->seededRecord('DRV001');
        $this->actingAs(User::where('nik', 'IT001')->firstOrFail());
        $eventsBefore = DB::table('attendance_events')->get()->toArray();
        $servicesBefore = DB::table('service_events')->get()->toArray();
        $sessionBefore = DB::table('work_sessions')->find($id);
        $auditCount = DB::table('audit_logs')->count();
        $this->get('/admin/it/attendance/'.$id)->assertOk()->assertViewIs('admin.workspace')
            ->assertSee('id="admin-attendance-detail"', false)->assertSee('Riwayat aktivitas')->assertSee('btn btn-outline-primary', false)
            ->assertDontSee('id="app"', false);
        $response = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.driver.nik', 'DRV001')->assertJsonPath('data.service_date', '2026-11-29')
            ->assertJsonCount(6, 'data.timeline')->assertJsonCount(2, 'data.services')->assertJsonCount(0, 'data.notes')->assertJsonCount(0, 'data.revisions')
            ->assertJsonPath('data.times.actual.start_at', '2026-11-28T22:15:00.000000Z')
            ->assertJsonPath('data.times.calculated.start_at', '2026-11-28T22:30:00.000000Z')
            ->assertJsonPath('data.times.recognized.start_at', '2026-11-28T22:30:00.000000Z')
            ->assertJsonPath('data.times.actual.duration_minutes', 735)->assertJsonPath('data.times.recognized.duration_minutes', 720)
            ->assertJsonPath('data.timeline.0.location_name', 'AST 1')->assertJsonPath('data.timeline.0.gps.latitude', -6.9)
            ->assertJsonMissingPath('data.timeline.0.idempotency_key')->assertJsonMissingPath('data.driver.password');
        $this->assertSame(['clock_in', 'drive_in', 'user_boarded', 'drive_in', 'user_dropped_off', 'clock_out'], array_column($response->json('data.timeline'), 'type'));
        $this->assertSame('departure', $response->json('data.timeline.1.phase'));
        $this->assertSame('return', $response->json('data.timeline.3.phase'));
        $this->assertEquals($eventsBefore, DB::table('attendance_events')->get()->toArray());
        $this->assertEquals($servicesBefore, DB::table('service_events')->get()->toArray());
        $this->assertEquals($sessionBefore, DB::table('work_sessions')->find($id));
        $this->assertDatabaseCount('audit_logs', $auditCount);
    }

    public function test_ga_with_view_only_can_read_detail_and_permission_revocation_is_enforced(): void
    {
        $id = $this->seededRecord('DRV001');
        DB::table('role_permissions')->where('role', 'ga')->where('ability', '!=', 'attendance.view')->delete();
        $this->actingAs(User::where('nik', 'GA001')->firstOrFail());
        $this->get('/admin/ga/attendance/'.$id)->assertOk();
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk();
        $this->get('/admin/it/attendance/'.$id)->assertForbidden();
        DB::table('role_permissions')->where('role', 'ga')->delete();
        $this->get('/admin/ga/attendance/'.$id)->assertForbidden();
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertForbidden();
    }

    public function test_missing_confirmation_is_not_fabricated_even_when_the_session_has_been_closed(): void
    {
        $id = $this->seededRecord('DRV008');
        $this->actingAs(User::where('nik', 'IT001')->firstOrFail());
        $response = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()
            ->assertJsonPath('data.services.0.boarded_at', null)->assertJsonCount(5, 'data.timeline');
        $this->assertNotContains('user_boarded', array_column($response->json('data.timeline'), 'type'));
        $this->assertSame(1, count($response->json('data.notes')));
    }

    public function test_correction_history_keeps_before_after_values_and_original_gps_evidence(): void
    {
        $id = $this->seededRecord('DRV007');
        $this->actingAs(User::where('nik', 'IT001')->firstOrFail());
        $response = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonCount(1, 'data.revisions')
            ->assertJsonPath('data.times.actual.start_at', '2026-11-27T22:45:00.000000Z')
            ->assertJsonPath('data.times.calculated.start_at', '2026-11-27T22:45:00.000000Z')
            ->assertJsonPath('data.times.recognized.start_at', '2026-11-27T22:30:00.000000Z')
            ->assertJsonPath('data.revisions.0.before.start_at', '2026-11-27T22:45:00.000000Z')
            ->assertJsonPath('data.revisions.0.after.start_at', '2026-11-27T22:30:00.000000Z')
            ->assertJsonPath('data.notes.0.phase', 'departure');
        $this->assertSame($response->json('data.times.actual.start_at'), $response->json('data.timeline.0.recorded_at'));
        $this->assertNotNull($response->json('data.timeline.0.gps.captured_at'));
    }

    public function test_different_users_and_saved_snapshots_are_preserved_in_each_phase(): void
    {
        $id = $this->seededRecord('DRV013');
        $this->actingAs(User::where('nik', 'IT001')->firstOrFail());
        $before = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->json('data');
        $this->assertNotSame($before['services'][0]['user']['name'], $before['services'][1]['user']['name']);
        $this->assertSame('Agus', $before['services'][1]['user']['name']);
        $this->assertSame($before['services'][0]['user']['name'], $before['timeline'][2]['actor']['name']);
        $this->assertSame($before['services'][1]['user']['name'], $before['timeline'][4]['actor']['name']);
        $service = DB::table('work_session_services')->where('work_session_id', $id)->first();
        $accountId = DB::table('passengers')->where('id', $service->passenger_id)->value('user_id');
        DB::table('users')->where('id', $accountId)->update(['name' => 'Nama master berubah']);
        DB::table('vehicles')->where('id', $service->vehicle_id)->update(['plate_number' => 'H 9999 ZZ']);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()
            ->assertJsonPath('data.services.0.user.name', $before['services'][0]['user']['name'])
            ->assertJsonPath('data.services.0.vehicle.plate_number', $before['services'][0]['vehicle']['plate_number']);
    }

    public function test_open_session_has_no_invented_return_events_or_duration_and_other_sessions_are_excluded(): void
    {
        $id = $this->seededRecord('DRV011');
        $this->actingAs(User::where('nik', 'IT001')->firstOrFail());
        $this->getJson('/api/v1/admin/attendance/'.$id.'?driver_id=1')->assertOk()
            ->assertJsonCount(3, 'data.timeline')->assertJsonCount(1, 'data.services')
            ->assertJsonCount(0, 'data.notes')->assertJsonCount(0, 'data.revisions')
            ->assertJsonPath('data.times.actual.end_at', null)->assertJsonPath('data.times.actual.duration_minutes', null)
            ->assertJsonPath('data.times.recognized.duration_minutes', null)->assertJsonPath('data.driver.nik', 'DRV011');
    }

    public function test_empty_legacy_record_and_zero_duration_remain_distinct(): void
    {
        $driver = Driver::factory()->create();
        $id = DB::table('work_sessions')->insertGetId(['driver_id' => $driver->id, 'service_date' => '2026-11-30', 'timezone' => 'Asia/Jakarta', 'status' => 'completed', 'created_by_user_id' => $driver->user_id, 'recognized_duration_minutes' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonCount(0, 'data.timeline')
            ->assertJsonCount(0, 'data.services')->assertJsonCount(0, 'data.notes')->assertJsonCount(0, 'data.revisions')
            ->assertJsonPath('data.times.actual.start_at', null)->assertJsonPath('data.times.actual.duration_minutes', null)
            ->assertJsonPath('data.times.recognized.duration_minutes', 0);
    }

    public function test_overnight_clock_out_keeps_original_service_date_and_full_duration(): void
    {
        $id = $this->seededRecord('DRV001');
        DB::table('work_sessions')->where('id', $id)->update(['calculated_end_at' => '2026-11-29 17:10:59', 'recognized_end_at' => '2026-11-29 17:10:59', 'calculated_duration_minutes' => 1120, 'recognized_duration_minutes' => 1120]);
        DB::table('attendance_events')->where('work_session_id', $id)->where('event_type', 'clock_out')->update(['recorded_at' => '2026-11-29 17:10:59']);
        $this->actingAs(User::where('nik', 'IT001')->firstOrFail());
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.service_date', '2026-11-29')
            ->assertJsonPath('data.timeline.5.recorded_at', '2026-11-29T17:10:59.000000Z')
            ->assertJsonPath('data.times.actual.duration_minutes', 1135)->assertJsonPath('data.times.recognized.duration_minutes', 1120);
    }
}
