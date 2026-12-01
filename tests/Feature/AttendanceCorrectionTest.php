<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkSession;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AttendanceCorrectionTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-11-30 12:00:00 Asia/Jakarta');
        $this->withoutVite();
    }

    private function scenario(string $nik = 'DRV004'): int
    {
        $this->seed(ScenarioSeeder::class);
        DB::table('attendance_policies')->where('code', 'DEFAULT')->update(['return_late_tolerance_minutes' => 10]);
        $this->actingAs(User::where('nik', 'IT001')->firstOrFail());

        return (int) DB::table('work_sessions as w')->join('drivers as d', 'd.id', '=', 'w.driver_id')->join('users as u', 'u.id', '=', 'd.user_id')->where('u.nik', $nik)->value('w.id');
    }

    /** @return array<string, mixed> */
    private function input(int $id): array
    {
        return ['start_at' => '2026-11-28T22:40:00.000000Z', 'end_at' => '2026-11-29T10:30:00.000000Z',
            'revision' => $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->json('data.correction_actions.revision')];
    }

    public function test_correction_requires_an_active_admin_with_view_and_edit_permission(): void
    {
        $url = '/api/v1/admin/attendance/99999/corrections';
        $this->postJson($url, [])->assertUnauthorized();
        foreach (['driver', 'user', 'ga'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->postJson($url, [])->assertForbidden();
        }
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'attendance.edit']);
        $this->postJson($url, [])->assertForbidden();
        $this->flushSession();
        $this->actingAs(User::factory()->it()->create(['is_active' => false]));
        $this->postJson($url, [])->assertUnauthorized();
    }

    public function test_correction_updates_only_recognized_times_and_keeps_original_gps_services_comparison_and_calculation(): void
    {
        $id = $this->scenario();
        $before = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->json('data');
        $session = DB::table('work_sessions')->find($id);
        $events = DB::table('attendance_events')->get()->toArray();
        $services = DB::table('service_events')->get()->toArray();
        $count = DB::table('attendance_revisions')->count();
        $response = $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', $this->input($id) + ['notes' => 'Disesuaikan berdasarkan catatan Driver.', 'status' => 'open', 'calculated_end_at' => '2000-01-01'])
            ->assertCreated()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.changed', true)->assertJsonPath('data.revision_number', 1)->assertJsonPath('data.recognized.duration_minutes', 710);
        $detail = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.times.recognized', $response->json('data.recognized'))->assertJsonPath('data.times.actual', $before['times']['actual'])
            ->assertJsonPath('data.times.calculated', $before['times']['calculated'])->assertJsonPath('data.return_comparison', $before['return_comparison'])
            ->assertJsonPath('data.revisions.0.before.duration_minutes', 750)->assertJsonPath('data.revisions.0.after.duration_minutes', 710)
            ->assertJsonPath('data.revisions.0.notes', 'Disesuaikan berdasarkan catatan Driver.');
        $this->getJson('/api/v1/admin/attendance?q=DRV004')->assertOk()->assertJsonPath('data.0.duration_minutes', 710)->assertJsonPath('data.0.end_at', '2026-11-29T10:30:00.000000Z');
        $this->assertSame($before['timeline'], $detail->json('data.timeline'));
        $this->assertEquals($events, DB::table('attendance_events')->get()->toArray());
        $this->assertEquals($services, DB::table('service_events')->get()->toArray());
        $after = DB::table('work_sessions')->find($id);
        foreach (['calculated_start_at', 'calculated_end_at', 'calculated_duration_minutes', 'calculation_snapshot', 'standard_start_at', 'review_status', 'status', 'service_date'] as $field) {
            $this->assertSame($session->$field, $after->$field);
        }
        $this->assertDatabaseCount('attendance_revisions', $count + 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance.corrected', 'actor_role' => 'it']);
        $revision = DB::table('attendance_revisions')->where('work_session_id', $id)->first();
        $evidence = json_decode($revision->evidence, true);
        $this->assertSame(2, count($evidence['attendance_event_ids']));
        $this->assertSame('admin_correction', $evidence['source']);
    }

    public function test_ga_can_correct_without_notes_or_review_permission_but_view_only_ga_cannot(): void
    {
        $id = $this->scenario();
        DB::table('role_permissions')->where('role', 'ga')->where('ability', '!=', 'attendance.view')->delete();
        $this->flushSession();
        $this->actingAs(User::where('nik', 'GA001')->firstOrFail());
        $input = $this->input($id);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertJsonPath('data.correction_actions.can_edit', false);
        $this->get('/admin/ga/attendance/'.$id)->assertOk()->assertDontSee('id="admin-attendance-correction"', false);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', $input)->assertForbidden();
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'attendance.edit']);
        $this->get('/admin/ga/attendance/'.$id)->assertOk()->assertSee('id="admin-attendance-correction"', false);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', $this->input($id))->assertCreated();
        $this->assertDatabaseHas('attendance_revisions', ['work_session_id' => $id, 'notes' => null]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance.corrected', 'actor_role' => 'ga']);
    }

    public function test_repeated_corrections_append_numbered_history_and_use_latest_recognized_values(): void
    {
        $id = $this->scenario('DRV007');
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', $this->input($id))->assertCreated()->assertJsonPath('data.revision_number', 2);
        $next = array_replace($this->input($id), ['end_at' => '2026-11-29T11:00:00.000000Z']);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', $next)->assertCreated()->assertJsonPath('data.revision_number', 3)->assertJsonPath('data.recognized.duration_minutes', 740);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonCount(3, 'data.revisions')
            ->assertJsonPath('data.revisions.0.before.duration_minutes', 710)->assertJsonPath('data.revisions.0.after.duration_minutes', 740)
            ->assertJsonPath('data.revisions.2.number', 1);
    }

    public function test_unchanged_times_are_a_no_op_and_duplicate_stale_requests_do_not_append_again(): void
    {
        $id = $this->scenario();
        $original = DB::table('work_sessions')->find($id);
        $count = DB::table('attendance_revisions')->count();
        $detail = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->json('data');
        $noOp = $detail['times']['recognized'];
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', ['start_at' => $noOp['start_at'], 'end_at' => $noOp['end_at'], 'revision' => $detail['correction_actions']['revision']])->assertOk()->assertJsonPath('data.changed', false);
        $this->assertEquals($original, DB::table('work_sessions')->find($id));
        $this->assertDatabaseCount('attendance_revisions', $count);
        $input = $this->input($id);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', $input)->assertCreated();
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', $input)->assertConflict()->assertJsonPath('message', 'Absensi telah berubah. Muat ulang sebelum menyimpan koreksi.');
        $this->assertDatabaseCount('attendance_revisions', $count + 1);
    }

    public function test_zero_duration_subminute_and_overnight_duration_keep_full_minutes_without_a_daily_cap(): void
    {
        $id = $this->scenario();
        foreach ([['2026-11-28T22:30:00.000001Z', '2026-11-28T22:31:00.000000Z', 0], ['2026-11-28T22:30:00Z', '2026-11-28T22:30:00Z', 0], ['2026-11-28T22:30:00Z', '2026-11-30T01:00:00.000Z', 1590]] as [$start, $end, $minutes]) {
            $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', array_replace($this->input($id), ['start_at' => $start, 'end_at' => $end]))->assertCreated()->assertJsonPath('data.recognized.duration_minutes', $minutes);
        }
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.service_date', '2026-11-29')->assertJsonPath('data.times.recognized.duration_minutes', 1590);
    }

    public function test_incomplete_cancelled_and_missing_sessions_cannot_be_corrected(): void
    {
        $id = $this->scenario('DRV011');
        $count = DB::table('attendance_revisions')->count();
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertJsonPath('data.correction_actions.can_edit', false);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', $this->input($id))->assertUnprocessable()->assertJsonPath('message', 'Koreksi hanya tersedia untuk absensi yang sudah selesai.');
        DB::table('work_sessions')->where('id', $id)->update(['status' => 'cancelled']);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', $this->input($id))->assertUnprocessable();
        $this->postJson('/api/v1/admin/attendance/99999/corrections', $this->input($id))->assertNotFound();
        $this->postJson('/api/v1/admin/attendance/not-a-number/corrections', $this->input($id))->assertNotFound();
        $this->assertDatabaseCount('attendance_revisions', $count);
        $this->assertDatabaseMissing('attendance_events', ['work_session_id' => $id, 'event_type' => 'clock_out']);
    }

    public function test_invalid_dates_missing_values_reversed_range_future_and_excessive_notes_are_rejected(): void
    {
        $id = $this->scenario();
        $input = $this->input($id);
        $before = DB::table('attendance_revisions')->count();
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', [])->assertUnprocessable()->assertJsonValidationErrors(['start_at', 'end_at', 'revision']);
        foreach (['invalid', '2026-02-30T00:00:00Z', '2026-11-29T12:30:00', '2026-11-29T12:30:00+07:00', '0000-11-29T12:30:00Z'] as $date) {
            $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', array_replace($input, ['start_at' => $date]))->assertUnprocessable()->assertJsonValidationErrors('start_at');
        }
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', array_replace($input, ['end_at' => '2026-11-28T22:39:59.999999Z']))->assertUnprocessable()->assertJsonPath('errors.end_at.0', 'Waktu pulang harus sama atau setelah waktu masuk.');
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', array_replace($input, ['start_at' => '2026-11-28T22:40:00.000002Z', 'end_at' => '2026-11-28T22:40:00.000001Z']))->assertUnprocessable()->assertJsonPath('errors.end_at.0', 'Waktu pulang harus sama atau setelah waktu masuk.');
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', array_replace($input, ['end_at' => '2026-12-01T00:00:00.000Z']))->assertUnprocessable()->assertJsonPath('errors.end_at.0', 'Waktu pulang tidak boleh melebihi waktu sekarang.');
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', $input + ['notes' => str_repeat('x', 1001)])->assertUnprocessable()->assertJsonValidationErrors('notes');
        $this->assertDatabaseCount('attendance_revisions', $before);
    }

    public function test_revision_is_bound_to_the_session_and_changed_permissions_are_enforced_on_submission(): void
    {
        $id = $this->scenario();
        $input = $this->input($id);
        $other = (int) DB::table('work_sessions')->where('id', '!=', $id)->value('id');
        $this->postJson('/api/v1/admin/attendance/'.$other.'/corrections', $input)->assertConflict();
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', array_replace($input, ['revision' => str_repeat('a', 64)]))->assertConflict();
        $this->flushSession();
        $this->actingAs(User::where('nik', 'GA001')->firstOrFail());
        $input = $this->input($id);
        DB::table('role_permissions')->where('role', 'ga')->where('ability', 'attendance.edit')->delete();
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', $input)->assertForbidden();
    }

    public function test_correction_retains_existing_reasonable_decision_and_invalidates_a_previously_open_review_form(): void
    {
        $id = $this->scenario();
        $detail = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->json('data');
        $stale = ['action' => 'accepted_as_reasonable', 'revision' => $detail['review_actions']['revision']];
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', $this->input($id))->assertCreated();
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $stale)->assertConflict();
        $detail = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->json('data');
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', ['action' => 'accepted_as_reasonable', 'revision' => $detail['review_actions']['revision']])->assertCreated();
        $next = array_replace($this->input($id), ['end_at' => '2026-11-29T10:45:00.000Z']);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', $next)->assertCreated();
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertJsonPath('data.return_comparison.reviewed', true)->assertJsonPath('data.return_comparison.deviation_minutes', 30)->assertJsonCount(1, 'data.reviews');
    }

    public function test_audit_failure_rolls_back_the_recognized_times_history_and_lock_version(): void
    {
        $id = $this->scenario();
        $input = $this->input($id);
        $session = DB::table('work_sessions')->find($id);
        $count = DB::table('attendance_revisions')->count();
        AuditLog::creating(function (): void {
            throw new \RuntimeException('Audit unavailable');
        });
        try {
            $this->postJson('/api/v1/admin/attendance/'.$id.'/corrections', $input)->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertEquals($session, DB::table('work_sessions')->find($id));
        $this->assertDatabaseCount('attendance_revisions', $count);
    }

    public function test_completed_legacy_session_can_be_corrected_without_inventing_missing_original_events(): void
    {
        $session = WorkSession::factory()->create(['status' => 'completed', 'recognized_start_at' => null, 'recognized_end_at' => null, 'recognized_duration_minutes' => null]);
        $this->actingAs(User::factory()->it()->create());
        $this->postJson('/api/v1/admin/attendance/'.$session->id.'/corrections', $this->input($session->id))->assertCreated();
        $this->getJson('/api/v1/admin/attendance/'.$session->id)->assertOk()->assertJsonCount(0, 'data.timeline')->assertJsonPath('data.times.actual.start_at', null)->assertJsonPath('data.revisions.0.before.start_at', null)->assertJsonPath('data.times.recognized.duration_minutes', 710);
    }
}
