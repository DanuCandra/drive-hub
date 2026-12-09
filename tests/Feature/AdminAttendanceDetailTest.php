<?php

namespace Tests\Feature;

use App\Models\AttendanceRevision;
use App\Models\User;
use App\Models\WorkSession;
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
        foreach (['driver', 'user', 'security', 'ga'] as $role) {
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

    public function test_ast_detail_contains_ordered_events_and_distinguishes_device_and_master_coordinates(): void
    {
        $id = $this->seededRecord('DRV001');
        $this->actingAs(User::where('nik', 'IT001')->firstOrFail());
        $eventsBefore = DB::table('attendance_events')->get()->toArray();
        $assignmentsBefore = DB::table('return_assignments')->get()->toArray();
        $recorded = DB::table('attendance_events')->where('work_session_id', $id)->get()->keyBy('event_type');
        $sessionBefore = DB::table('work_sessions')->find($id);
        $auditCount = DB::table('audit_logs')->count();
        $this->get('/admin/it/attendance/'.$id)->assertOk()->assertViewIs('admin.workspace')
            ->assertSee('id="admin-attendance-detail"', false)->assertSee('Riwayat aktivitas')->assertSee('Peta absensi')->assertSee('btn btn-outline-primary', false)
            ->assertSee('class="card-footer border-top pt-5 d-none" data-attendance-correct-footer hidden', false)
            ->assertDontSee('id="app"', false);
        $response = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.driver.nik', 'DRV001')->assertJsonPath('data.service_date', '2026-11-28')
            ->assertJsonCount(3, 'data.timeline')->assertJsonCount(0, 'data.revisions')
            ->assertJsonPath('data.times.actual.start_at', '2026-11-28T00:12:00.000000Z')
            ->assertJsonPath('data.times.recognized.duration_minutes', 615)
            ->assertJsonPath('data.timeline.0.location.name', 'AST 1')
            ->assertJsonPath('data.timeline.0.location.source', 'gps')
            ->assertJsonPath('data.timeline.0.location.latitude', (float) $recorded['clock_in']->latitude)
            ->assertJsonPath('data.timeline.0.location.longitude', (float) $recorded['clock_in']->longitude)
            ->assertJsonPath('data.timeline.0.location.accuracy_meters', 8)
            ->assertJsonPath('data.timeline.1.selection.clock_out_by', 'Security')
            ->assertJsonMissingPath('data.timeline.1.location')
            ->assertJsonPath('data.timeline.2.actor.role', 'security')
            ->assertJsonPath('data.timeline.2.location.name', 'AST 2')
            ->assertJsonPath('data.timeline.2.location.source', 'master')
            ->assertJsonPath('data.timeline.2.location.longitude', (float) $recorded['clock_out']->longitude)
            ->assertJsonPath('data.timeline.2.location.accuracy_meters', null)
            ->assertJsonPath('data.timeline.2.location.captured_at', null)
            ->assertJsonMissingPath('data.timeline.0.idempotency_key')->assertJsonMissingPath('data.driver.password');
        $this->assertSame(['clock_in', 'drive_in', 'clock_out'], array_column($response->json('data.timeline'), 'type'));
        $this->assertEquals($eventsBefore, DB::table('attendance_events')->get()->toArray());
        $this->assertEquals($assignmentsBefore, DB::table('return_assignments')->get()->toArray());
        $this->assertEquals($sessionBefore, DB::table('work_sessions')->find($id));
        $this->assertDatabaseCount('audit_logs', $auditCount);
    }

    public function test_ga_with_view_only_can_read_detail_and_permission_revocation_is_enforced(): void
    {
        $id = $this->seededRecord('DRV001');
        DB::table('role_permissions')->where('role', 'ga')->where('ability', '!=', 'attendance.view')->delete();
        $this->actingAs(User::where('nik', 'GA001')->firstOrFail());
        $this->get('/admin/ga/attendance/'.$id)->assertOk()
            ->assertDontSee('id="attendance-correct"', false)
            ->assertDontSee('data-attendance-correct-footer', false);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()
            ->assertJsonPath('data.correction_actions.can_edit', false)->assertJsonPath('data.timeline.0.location.source', 'gps');
        $this->get('/admin/it/attendance/'.$id)->assertForbidden();
        DB::table('role_permissions')->where('role', 'ga')->delete();
        $this->get('/admin/ga/attendance/'.$id)->assertForbidden();
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertForbidden();
    }

    public function test_correction_appears_at_the_time_it_was_made_among_other_events(): void
    {
        $id = $this->seededRecord('DRV001');
        AttendanceRevision::factory()->create([
            'work_session_id' => $id,
            'revised_at' => '2026-11-28 02:00:00',
            'before_start_at' => '2026-11-28 00:12:00', 'after_start_at' => '2026-11-28 00:10:00',
            'before_end_at' => null, 'after_end_at' => null,
        ]);
        $this->actingAs(User::where('nik', 'IT001')->firstOrFail());
        $response = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()
            ->assertJsonPath('data.timeline.1.recorded_at', '2026-11-28T02:00:00.000000Z')
            ->assertJsonMissingPath('data.timeline.1.location');
        $this->assertSame(['clock_in', 'correction', 'drive_in', 'clock_out'], array_column($response->json('data.timeline'), 'type'));
    }

    public function test_correction_history_keeps_before_after_values_and_original_gps_evidence(): void
    {
        $id = $this->seededRecord('DRV006');
        $this->actingAs(User::where('nik', 'IT001')->firstOrFail());
        $response = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonCount(1, 'data.revisions')
            ->assertJsonPath('data.times.actual.start_at', '2026-11-27T01:16:00.000000Z')
            ->assertJsonPath('data.times.actual.end_at', null)
            ->assertJsonPath('data.times.recognized.start_at', '2026-11-27T01:05:00.000000Z')
            ->assertJsonPath('data.times.recognized.end_at', '2026-11-27T11:10:00.000000Z')
            ->assertJsonPath('data.timeline.2.correction.before.start_at', '2026-11-27T01:16:00.000000Z')
            ->assertJsonPath('data.timeline.2.correction.after.end_at', '2026-11-27T11:10:00.000000Z')
            ->assertJsonMissingPath('data.timeline.2.location');
        $this->assertSame(['clock_in', 'drive_in', 'correction'], array_column($response->json('data.timeline'), 'type'));
        $this->assertSame($response->json('data.times.actual.start_at'), $response->json('data.timeline.0.recorded_at'));
        $this->assertNotNull($response->json('data.timeline.0.location.captured_at'));
    }

    public function test_mess_reassignment_shows_both_snapshots_and_the_user_clock_out(): void
    {
        $id = $this->seededRecord('DRV005');
        $this->actingAs(User::where('nik', 'IT001')->firstOrFail());
        $before = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->json('data');
        $this->assertSame(['clock_in', 'drive_in', 'return_reassigned', 'clock_out'], array_column($before['timeline'], 'type'));
        $this->assertSame('Mr Khoo', $before['timeline'][1]['selection']['clock_out_by']);
        $this->assertSame($before['timeline'][1]['selection'], $before['timeline'][2]['previous_selection']);
        $this->assertSame('Mr Tan', $before['timeline'][2]['selection']['clock_out_by']);
        $this->assertSame(['name' => 'Mr Tan', 'role' => 'user'], $before['timeline'][3]['actor']);
        $this->assertSame('gps', $before['timeline'][3]['location']['source']);
        $assignment = DB::table('return_assignments')->where('work_session_id', $id)->orderBy('selected_at')->first();
        $accountId = DB::table('passengers')->where('id', $assignment->passenger_id)->value('user_id');
        DB::table('users')->where('id', $accountId)->update(['name' => 'Nama master berubah']);
        DB::table('vehicles')->where('id', $assignment->vehicle_id)->update(['plate_number' => 'H 9999 ZZ']);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()
            ->assertJsonPath('data.timeline.1.selection', $before['timeline'][1]['selection'])
            ->assertJsonPath('data.timeline.2.selection', $before['timeline'][2]['selection']);
    }

    public function test_open_session_has_no_invented_return_events_or_duration_and_other_sessions_are_excluded(): void
    {
        $id = $this->seededRecord('DRV004');
        $this->actingAs(User::where('nik', 'IT001')->firstOrFail());
        $this->getJson('/api/v1/admin/attendance/'.$id.'?driver_id=1')->assertOk()
            ->assertJsonCount(1, 'data.timeline')->assertJsonPath('data.timeline.0.type', 'clock_in')
            ->assertJsonCount(0, 'data.revisions')
            ->assertJsonPath('data.times.actual.end_at', null)
            ->assertJsonPath('data.times.recognized.duration_minutes', null)->assertJsonPath('data.driver.nik', 'DRV004');
    }

    public function test_record_without_observed_events_can_have_a_recognized_zero_duration(): void
    {
        $session = WorkSession::factory()->create([
            'recognized_start_at' => '2026-11-30 02:00:00', 'recognized_end_at' => '2026-11-30 02:00:00',
            'recognized_duration_minutes' => 0,
        ]);
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/admin/attendance/'.$session->id)->assertOk()->assertJsonCount(0, 'data.timeline')
            ->assertJsonCount(0, 'data.revisions')
            ->assertJsonPath('data.times.actual.start_at', null)
            ->assertJsonPath('data.times.recognized.duration_minutes', 0);
    }

    public function test_overnight_clock_out_keeps_original_service_date_and_full_duration(): void
    {
        $id = $this->seededRecord('DRV010');
        $this->actingAs(User::where('nik', 'IT001')->firstOrFail());
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.service_date', '2026-11-26')
            ->assertJsonPath('data.timeline.2.recorded_at', '2026-11-26T17:30:00.000000Z')
            ->assertJsonPath('data.times.recognized.duration_minutes', 570);
    }
}
