<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReturnAttendanceReviewTest extends TestCase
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

    private function scenario(string $nik = 'DRV004', ?int $limit = 10): int
    {
        $this->seed(ScenarioSeeder::class);
        DB::table('attendance_policies')->where('code', 'DEFAULT')->update(['return_late_tolerance_minutes' => $limit]);
        $this->actingAs(User::where('nik', 'IT001')->firstOrFail());

        return (int) DB::table('work_sessions as w')->join('drivers as d', 'd.id', '=', 'w.driver_id')->join('users as u', 'u.id', '=', 'd.user_id')->where('u.nik', $nik)->value('w.id');
    }

    /** @return array<string, mixed> */
    private function input(int $id, string $action = 'accepted_as_reasonable'): array
    {
        return ['action' => $action, 'revision' => $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->json('data.review_actions.revision')];
    }

    public function test_review_requires_authenticated_active_admin_with_view_and_review_permissions(): void
    {
        $url = '/api/v1/admin/attendance/99999/reviews';
        $this->postJson($url, [])->assertUnauthorized();
        foreach (['driver', 'user', 'ga'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->postJson($url, [])->assertForbidden();
        }
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'attendance.review']);
        $this->postJson($url, [])->assertForbidden();
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'attendance.view']);
        $this->postJson($url, ['action' => 'accepted_as_reasonable', 'revision' => str_repeat('a', 64)])->assertNotFound();
        $this->flushSession();
        $this->actingAs(User::factory()->it()->create(['is_active' => false]));
        $this->postJson($url, [])->assertUnauthorized();
    }

    public function test_accepting_late_return_preserves_all_times_gps_standards_and_notes_and_updates_list_and_detail(): void
    {
        $id = $this->scenario();
        $before = DB::table('work_sessions')->find($id);
        $attendance = DB::table('attendance_events')->get()->toArray();
        $services = DB::table('service_events')->get()->toArray();
        $count = DB::table('attendance_reviews')->count();
        $response = $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $this->input($id) + ['notes' => 'Antrean di pintu AST.', 'recognized_end_at' => '2000-01-01'])->assertCreated()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.action', 'accepted_as_reasonable')->assertJsonPath('data.notes', 'Antrean di pintu AST.');
        $this->assertDatabaseCount('attendance_reviews', $count + 1);
        $this->assertDatabaseHas('attendance_reviews', ['id' => $response->json('data.id'), 'previous_status' => 'needs_review', 'new_status' => 'reviewed']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance.return.accepted_as_reasonable', 'actor_role' => 'it']);
        $detail = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.return_comparison.status', 'late')->assertJsonPath('data.return_comparison.deviation_minutes', 30)->assertJsonPath('data.return_comparison.needs_attention', false)->assertJsonPath('data.return_comparison.reviewed', true)->assertJsonPath('data.review_actions.can_accept', false)->assertJsonPath('data.review_actions.can_reopen', true)->assertJsonCount(1, 'data.reviews');
        $this->getJson('/api/v1/admin/attendance?q=DRV004')->assertOk()->assertJsonPath('data.0.return_comparison', $detail->json('data.return_comparison'));
        $after = DB::table('work_sessions')->find($id);
        foreach (['calculated_start_at', 'calculated_end_at', 'calculated_duration_minutes', 'recognized_start_at', 'recognized_end_at', 'recognized_duration_minutes', 'calculation_snapshot', 'review_status'] as $column) {
            $this->assertSame($before->$column, $after->$column);
        }
        $this->assertSame((int) $before->lock_version + 1, (int) $after->lock_version);
        $this->assertEquals($attendance, DB::table('attendance_events')->get()->toArray());
        $this->assertEquals($services, DB::table('service_events')->get()->toArray());
        $this->assertDatabaseCount('attendance_revisions', 1);
    }

    public function test_ga_with_review_permission_can_accept_without_notes_and_without_edit_permission(): void
    {
        $id = $this->scenario();
        DB::table('role_permissions')->where('role', 'ga')->whereNotIn('ability', ['attendance.view', 'attendance.review'])->delete();
        $this->actingAs(User::where('nik', 'GA001')->firstOrFail());
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $this->input($id))->assertCreated()->assertJsonPath('data.notes', null);
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance.return.accepted_as_reasonable', 'actor_role' => 'ga']);
    }

    public function test_view_only_ga_sees_the_decision_but_cannot_open_or_submit_review_controls(): void
    {
        $id = $this->scenario();
        $input = $this->input($id);
        DB::table('role_permissions')->where('role', 'ga')->where('ability', '!=', 'attendance.view')->delete();
        $this->flushSession();
        $this->actingAs(User::where('nik', 'GA001')->firstOrFail());
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.review_actions.can_accept', false)->assertJsonPath('data.review_actions.can_reopen', false);
        $this->get('/admin/ga/attendance/'.$id)->assertOk()->assertDontSee('id="admin-attendance-review"', false);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $input)->assertForbidden();
    }

    public function test_normal_faster_open_cancelled_unconfigured_or_incomplete_returns_cannot_be_approved(): void
    {
        $id = $this->scenario();
        $count = DB::table('attendance_reviews')->count();
        foreach (['DRV001', 'DRV014'] as $nik) {
            $normal = (int) DB::table('work_sessions')->where('driver_id', DB::table('drivers')->join('users', 'users.id', '=', 'drivers.user_id')->where('users.nik', $nik)->value('drivers.id'))->value('id');
            $this->postJson('/api/v1/admin/attendance/'.$normal.'/reviews', $this->input($normal))->assertUnprocessable();
        }
        foreach (['open', 'cancelled'] as $status) {
            DB::table('work_sessions')->where('id', $id)->update(['status' => $status]);
            $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $this->input($id))->assertUnprocessable();
        }
        DB::table('work_sessions')->where('id', $id)->update(['status' => 'completed']);
        DB::table('attendance_policies')->where('code', 'DEFAULT')->update(['return_late_tolerance_minutes' => null]);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $this->input($id))->assertUnprocessable();
        DB::table('attendance_policies')->where('code', 'DEFAULT')->update(['return_late_tolerance_minutes' => 10]);
        DB::table('attendance_events')->where('work_session_id', $id)->where('event_type', 'clock_out')->update(['location_id' => null]);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $this->input($id))->assertUnprocessable();
        $this->assertDatabaseCount('attendance_reviews', $count);
    }

    public function test_reopening_retains_the_previous_decision_and_duplicate_submission_is_rejected(): void
    {
        $id = $this->scenario();
        $input = $this->input($id);
        $before = DB::table('attendance_reviews')->count();
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $input)->assertCreated();
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $input)->assertConflict();
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $this->input($id, 'reopened'))->assertCreated()->assertJsonPath('data.action', 'reopened');
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.return_comparison.needs_attention', true)->assertJsonPath('data.return_comparison.reviewed', false)->assertJsonPath('data.review_actions.can_accept', true)->assertJsonCount(2, 'data.reviews')->assertJsonPath('data.reviews.1.action', 'accepted_as_reasonable');
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $this->input($id, 'reopened'))->assertUnprocessable();
        $this->assertDatabaseCount('attendance_reviews', $before + 2);
    }

    public function test_changed_limit_or_work_session_version_rejects_a_stale_decision(): void
    {
        $id = $this->scenario();
        $input = $this->input($id);
        DB::table('attendance_policies')->where('code', 'DEFAULT')->update(['return_late_tolerance_minutes' => 5]);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $input)->assertConflict()->assertJsonPath('message', 'Data pemeriksaan telah berubah. Muat ulang sebelum menyimpan.');
        $input = $this->input($id);
        DB::table('work_sessions')->where('id', $id)->increment('lock_version');
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $input)->assertConflict();
    }

    public function test_policy_changes_reevaluate_raw_delta_without_erasing_a_decision_on_the_same_journey(): void
    {
        $id = $this->scenario();
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $this->input($id))->assertCreated();
        DB::table('attendance_policies')->where('code', 'DEFAULT')->update(['return_late_tolerance_minutes' => 30]);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.return_comparison.status', 'within')->assertJsonPath('data.return_comparison.reviewed', true)->assertJsonPath('data.return_comparison.late_tolerance_minutes', 30);
        DB::table('attendance_policies')->where('code', 'DEFAULT')->update(['return_late_tolerance_minutes' => 0]);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.return_comparison.status', 'late')->assertJsonPath('data.return_comparison.needs_attention', false)->assertJsonPath('data.return_comparison.deviation_minutes', 30)->assertJsonCount(1, 'data.reviews');
    }

    public function test_a_decision_is_not_reused_for_changed_evidence_and_a_legacy_review_has_no_implicit_approval(): void
    {
        $id = $this->scenario();
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $this->input($id))->assertCreated();
        $clockOut = DB::table('attendance_events')->where('work_session_id', $id)->where('event_type', 'clock_out')->first();
        DB::table('attendance_events')->where('id', $clockOut->id)->update(['recorded_at' => CarbonImmutable::parse($clockOut->recorded_at, 'UTC')->addMinutes(5)]);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.return_comparison.reviewed', false)->assertJsonPath('data.return_comparison.needs_attention', true)->assertJsonCount(1, 'data.reviews');
        DB::table('attendance_reviews')->where('work_session_id', $id)->update(['comparison_snapshot' => null]);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.return_comparison.reviewed', false)->assertJsonCount(0, 'data.reviews');
    }

    public function test_invalid_action_token_and_long_notes_never_create_a_decision(): void
    {
        $id = $this->scenario();
        $input = $this->input($id);
        $before = DB::table('attendance_reviews')->count();
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', [])->assertUnprocessable()->assertJsonValidationErrors(['action', 'revision']);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', array_replace($input, ['action' => 'corrected']))->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $input + ['notes' => str_repeat('x', 1001)])->assertUnprocessable()->assertJsonValidationErrors('notes');
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', array_replace($input, ['revision' => str_repeat('a', 64)]))->assertConflict();
        $this->assertDatabaseCount('attendance_reviews', $before);
    }

    public function test_audit_failure_rolls_back_the_decision_and_session_version(): void
    {
        $id = $this->scenario();
        $input = $this->input($id);
        $before = DB::table('work_sessions')->find($id);
        $count = DB::table('attendance_reviews')->count();
        AuditLog::creating(function (): void {
            throw new \RuntimeException('Audit unavailable');
        });
        try {
            $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $input)->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertEquals($before, DB::table('work_sessions')->find($id));
        $this->assertDatabaseCount('attendance_reviews', $count);
    }

    public function test_mess_delay_can_be_reviewed_against_zero_standard_without_changing_clock_out(): void
    {
        $id = $this->scenario('DRV003', 5);
        $event = DB::table('attendance_events')->where('work_session_id', $id)->where('event_type', 'clock_out')->first();
        $delayed = CarbonImmutable::parse($event->recorded_at, 'UTC')->addMinutes(7)->format('Y-m-d H:i:s.u');
        DB::table('attendance_events')->where('id', $event->id)->update(['recorded_at' => $delayed]);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/reviews', $this->input($id))->assertCreated();
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.return_comparison.basis', 'MESS')
            ->assertJsonPath('data.return_comparison.standard_minutes', 0)->assertJsonPath('data.return_comparison.deviation_minutes', 7)
            ->assertJsonPath('data.return_comparison.reviewed', true)->assertJsonPath('data.return_comparison.needs_attention', false);
        $this->assertDatabaseHas('attendance_events', ['id' => $event->id, 'recorded_at' => $delayed]);
    }

    public function test_seeded_reasonable_delay_has_a_matching_decision_on_the_return_journey(): void
    {
        $id = $this->scenario('DRV015');
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.return_comparison.status', 'late')
            ->assertJsonPath('data.return_comparison.reviewed', true)->assertJsonPath('data.return_comparison.needs_attention', false)
            ->assertJsonPath('data.review_actions.can_reopen', true)->assertJsonCount(1, 'data.reviews');
    }
}
