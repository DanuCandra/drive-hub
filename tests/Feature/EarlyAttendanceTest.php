<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class EarlyAttendanceTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo(CarbonImmutable::parse('2026-12-01 05:00:00.123456', 'Asia/Jakarta'));
        $this->withoutVite();
    }

    /** @return array<string, mixed> */
    private function fix(): array
    {
        return ['latitude' => 0, 'longitude' => 0, 'accuracy_meters' => 5, 'captured_at' => now('UTC')->format('Y-m-d\TH:i:s.v\Z'), 'idempotency_key' => (string) Str::uuid()];
    }

    /** @return array{Driver, string, array<string, mixed>} */
    private function submit(string $type = 'AST'): array
    {
        $driver = Driver::factory()->create();
        Location::factory()->create(['latitude' => 0, 'longitude' => 0, 'type' => $type, 'clock_in_time' => $type === 'AST' ? '05:30:00' : '06:00:00']);
        $this->actingAs($driver->user);
        $fix = $this->fix() + ['driver_note' => 'Penjemputan pagi.'];
        $id = $this->postJson('/api/v1/portal/early-clock-in', $fix)->assertCreated()->assertJsonPath('data.early_status', 'pending')->json('data.work_session_id');

        return [$driver, $id, $fix];
    }

    private function admin(): User
    {
        $this->flushSession();
        $admin = User::factory()->it()->create();
        $this->actingAs($admin);

        return $admin;
    }

    /** @return array<string, string> */
    private function decision(string $id, string $decision = 'approved'): array
    {
        return ['decision' => $decision, 'revision' => $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->json('data.early_actions.revision')];
    }

    /** @return array<string, array{string, string}> */
    public static function sites(): array
    {
        return ['AST' => ['AST', '2026-11-30T22:30:00.000000Z'], 'MESS' => ['MESS', '2026-11-30T23:00:00.000000Z']];
    }

    #[DataProvider('sites')]
    public function test_request_keeps_standard_until_approved_and_retains_actual_time_and_gps(string $type, string $standard): void
    {
        [$driver, $id] = $this->submit($type);
        $this->getJson('/api/v1/portal/overview')->assertOk()->assertJsonPath('data.attendance.early_status', 'pending')->assertJsonPath('data.attendance.start_at', $standard)->assertJsonPath('data.attendance.can_start_return', false);
        $event = DB::table('attendance_events')->first();
        $session = DB::table('work_sessions')->first();
        $this->assertSame('2026-12-01', $session->service_date);
        $this->assertNull($session->recognized_duration_minutes);
        $this->assertSame('2026-11-30 22:00:00.123456', $event->recorded_at);
        $this->assertEquals(0, $event->latitude);
        $this->assertEquals(5, $event->accuracy_meters);
        $this->assertDatabaseCount('early_attendance_requests', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance.early_requested']);
        $this->admin();
        $this->postJson('/api/v1/admin/attendance/'.$id.'/early-review', $this->decision($id))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.recognized.start_at', '2026-11-30T22:00:00.123456Z')->assertJsonPath('data.recognized.end_at', null);
        $detail = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.early_request.status', 'approved')->assertJsonPath('data.early_actions.can_review', false)->assertJsonPath('data.times.calculated.start_at', $standard)->assertJsonPath('data.revisions.0.before.start_at', $standard)->assertJsonPath('data.revisions.0.after.start_at', '2026-11-30T22:00:00.123456Z');
        $this->assertEquals($event, DB::table('attendance_events')->first());
        $this->assertDatabaseCount('service_events', 0);
        $this->flushSession();
        $this->actingAs($driver->user);
        $this->getJson('/api/v1/portal/overview')->assertOk()->assertJsonPath('data.attendance.early_status', 'approved')->assertJsonPath('data.attendance.can_start_return', false);
    }

    public function test_requests_are_idempotent_and_conflicting_modes_notes_or_gps_are_rejected(): void
    {
        [$driver, $id, $fix] = $this->submit();
        $this->travel(2)->hours();
        $this->postJson('/api/v1/portal/early-clock-in', $fix)->assertOk()->assertJsonPath('data.replayed', true);
        $this->postJson('/api/v1/portal/early-clock-in', array_replace($fix, ['driver_note' => 'Berubah']))->assertConflict();
        $this->postJson('/api/v1/portal/early-clock-in', array_replace($fix, ['latitude' => .01]))->assertConflict();
        unset($fix['driver_note']);
        $this->postJson('/api/v1/portal/clock-in', $fix)->assertConflict();
        $this->postJson('/api/v1/portal/early-clock-in', $this->fix())->assertConflict();
        $this->assertDatabaseCount('work_sessions', 1);
        $this->assertDatabaseCount('attendance_events', 1);
        $this->assertDatabaseCount('early_attendance_requests', 1);
        $this->assertDatabaseCount('audit_logs', 2);
        $this->admin();
        $this->postJson('/api/v1/admin/attendance/'.$id.'/early-review', $this->decision($id))->assertOk();
        $this->flushSession();
        $this->actingAs($driver->user);
        $fix['driver_note'] = 'Penjemputan pagi.';
        $this->postJson('/api/v1/portal/early-clock-in', $fix)->assertOk()->assertJsonPath('data.early_status', 'approved');
    }

    public function test_normal_clock_in_cannot_be_replayed_as_an_early_request(): void
    {
        $this->travelTo('2026-12-01 05:15:00 Asia/Jakarta');
        $this->actingAs(Driver::factory()->create()->user);
        Location::factory()->create(['latitude' => 0, 'longitude' => 0, 'clock_in_time' => '05:30:00']);
        $fix = $this->fix();
        $this->postJson('/api/v1/portal/clock-in', $fix)->assertCreated();
        $this->postJson('/api/v1/portal/early-clock-in', $fix)->assertConflict();
        $this->assertDatabaseCount('early_attendance_requests', 0);
    }

    public function test_early_action_rejects_invalid_gps_outside_radius_and_times_at_or_after_opening(): void
    {
        $this->actingAs(Driver::factory()->create()->user);
        $this->postJson('/api/v1/portal/early-clock-in', $this->fix())->assertUnprocessable();
        Location::factory()->create(['latitude' => 0, 'longitude' => 0, 'clock_in_time' => '05:30:00']);
        foreach ([['latitude' => .1], ['accuracy_meters' => 5000], ['captured_at' => now('UTC')->subMinutes(2)->format('Y-m-d\TH:i:s.v\Z')], ['approved_start_at' => now()->toISOString()], ['driver_note' => str_repeat('a', 1001)]] as $invalid) {
            $this->postJson('/api/v1/portal/early-clock-in', array_replace($this->fix(), $invalid))->assertUnprocessable();
        }
        $locationFix = $this->fix();
        unset($locationFix['idempotency_key']);
        $this->postJson('/api/v1/portal/location-check', $locationFix)->assertOk()->assertJsonPath('data.early_clock_in_available', true);
        $this->travelTo('2026-12-01 05:15:00 Asia/Jakarta');
        $locationFix = $this->fix();
        unset($locationFix['idempotency_key']);
        $this->postJson('/api/v1/portal/location-check', $locationFix)->assertOk()->assertJsonPath('data.early_clock_in_available', false);
        $this->postJson('/api/v1/portal/early-clock-in', $this->fix())->assertUnprocessable()->assertJsonValidationErrors('early_clock_in');
        $this->travel(10)->minutes();
        $this->postJson('/api/v1/portal/early-clock-in', $this->fix())->assertUnprocessable();
        $this->assertDatabaseCount('work_sessions', 0);
    }

    public function test_active_driver_role_and_profile_are_required(): void
    {
        $this->postJson('/api/v1/portal/early-clock-in', $this->fix())->assertUnauthorized();
        foreach (['user', 'ga', 'it'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->postJson('/api/v1/portal/early-clock-in', $this->fix())->assertForbidden();
        }
        $this->flushSession();
        $this->actingAs(User::factory()->driver()->create());
        $this->postJson('/api/v1/portal/early-clock-in', $this->fix())->assertUnprocessable();
        $this->flushSession();
        $this->actingAs(Driver::factory()->create()->user->forceFill(['is_active' => false]));
        $this->postJson('/api/v1/portal/early-clock-in', $this->fix())->assertUnauthorized();
        $this->assertDatabaseCount('early_attendance_requests', 0);
    }

    public function test_rejection_preserves_all_times_and_cannot_be_decided_twice(): void
    {
        [$driver, $id] = $this->submit();
        $before = DB::table('work_sessions')->find($id);
        $this->admin();
        $input = $this->decision($id, 'rejected') + ['notes' => 'Jadwal tetap.'];
        $this->postJson('/api/v1/admin/attendance/'.$id.'/early-review', $input)->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->postJson('/api/v1/admin/attendance/'.$id.'/early-review', $input)->assertConflict();
        $this->assertSame($before->recognized_start_at, DB::table('work_sessions')->find($id)->recognized_start_at);
        $this->assertDatabaseCount('attendance_revisions', 0);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.early_request.review_notes', 'Jadwal tetap.');
    }

    public function test_review_requires_view_and_review_grants_and_read_only_ga_sees_no_actions(): void
    {
        $this->postJson('/api/v1/admin/attendance/99999/early-review', [])->assertUnauthorized();
        [$driver, $id] = $this->submit();
        $this->flushSession();
        $url = '/api/v1/admin/attendance/'.$id.'/early-review';
        $ga = User::factory()->ga()->create();
        $this->actingAs($ga);
        $this->postJson($url, [])->assertForbidden();
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'attendance.view']);
        $data = $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.early_actions.can_review', false)->json('data');
        $this->postJson($url, ['decision' => 'approved', 'revision' => $data['early_actions']['revision']])->assertForbidden();
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'attendance.review']);
        $this->postJson($url, $this->decision($id))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance.early_approved', 'actor_role' => 'ga']);
        $this->flushSession();
        $this->actingAs($driver->user);
        $this->postJson($url, [])->assertForbidden();
    }

    public function test_stale_review_after_session_change_is_rejected_then_can_reload_without_overwriting_end(): void
    {
        [, $id] = $this->submit();
        $this->admin();
        $input = $this->decision($id);
        DB::table('work_sessions')->where('id', $id)->update(['status' => 'completed', 'recognized_end_at' => '2026-12-01 10:00:30.123456', 'recognized_duration_minutes' => 690, 'lock_version' => 2]);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/early-review', $input)->assertConflict();
        $this->postJson('/api/v1/admin/attendance/'.$id.'/early-review', $this->decision($id))->assertOk()->assertJsonPath('data.recognized.duration_minutes', 720)->assertJsonPath('data.recognized.end_at', '2026-12-01T10:00:30.123456Z');
        $this->postJson('/api/v1/admin/attendance/'.$id.'/early-review', $this->decision($id))->assertConflict();
        $this->assertDatabaseCount('attendance_revisions', 1);
    }

    public function test_approved_open_session_keeps_start_when_driver_clocks_out_after_midnight(): void
    {
        [$driver, $id] = $this->submit();
        $this->admin();
        $this->postJson('/api/v1/admin/attendance/'.$id.'/early-review', $this->decision($id))->assertOk();
        $this->flushSession();
        $this->actingAs($driver->user);
        $passenger = Passenger::factory()->create();
        $service = $this->postJson('/api/v1/portal/departure/drive-in', $this->fix() + ['work_session_id' => $id, 'passenger_id' => $passenger->id, 'vehicle_id' => $driver->default_vehicle_id, 'origin_type' => 'AST'])->assertCreated()->json('data.id');
        $this->flushSession();
        $this->actingAs($passenger->user);
        $this->postJson('/api/v1/portal/services/'.$service.'/board', $this->fix())->assertCreated();
        $this->travelTo('2026-12-01 23:00:00 Asia/Jakarta');
        $this->flushSession();
        $this->actingAs($driver->user);
        $service = $this->postJson('/api/v1/portal/return/drive-in', $this->fix() + ['work_session_id' => $id, 'passenger_id' => $passenger->id, 'vehicle_id' => $driver->default_vehicle_id, 'origin_type' => 'AST'])->assertCreated()->json('data.id');
        $this->flushSession();
        $this->actingAs($passenger->user);
        $this->postJson('/api/v1/portal/services/'.$service.'/drop-off', $this->fix())->assertCreated();
        $this->travelTo('2026-12-02 00:30:59 Asia/Jakarta');
        $this->flushSession();
        $this->actingAs($driver->user);
        $this->postJson('/api/v1/portal/sessions/'.$id.'/clock-out', $this->fix())->assertCreated()->assertJsonPath('data.duration_minutes', 1170);
        $this->assertDatabaseHas('work_sessions', ['id' => $id, 'service_date' => '2026-12-01', 'recognized_duration_minutes' => 1170, 'calculated_duration_minutes' => 1140]);
    }

    public function test_audit_failure_rolls_back_request_and_decision_with_no_partial_time_change(): void
    {
        [$driver, $id] = $this->submit();
        $this->admin();
        $input = $this->decision($id);
        $before = DB::table('work_sessions')->find($id);
        AuditLog::creating(function (AuditLog $log): void {
            if ($log->action === 'attendance.early_approved') {
                throw new RuntimeException('Audit unavailable');
            }
        });
        try {
            $this->postJson('/api/v1/admin/attendance/'.$id.'/early-review', $input)->assertServerError();
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertEquals($before, DB::table('work_sessions')->find($id));
        $this->assertDatabaseHas('early_attendance_requests', ['work_session_id' => $id, 'status' => 'pending']);
        $this->assertDatabaseCount('attendance_revisions', 0);
        $this->flushSession();
        $this->actingAs(Driver::factory()->create()->user);
        AuditLog::creating(function (AuditLog $log): void {
            if ($log->action === 'attendance.early_requested') {
                throw new RuntimeException('Audit unavailable');
            }
        });
        try {
            $this->postJson('/api/v1/portal/early-clock-in', $this->fix())->assertServerError();
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertDatabaseCount('work_sessions', 1);
        $this->assertDatabaseCount('attendance_events', 1);
        $this->assertDatabaseCount('early_attendance_requests', 1);
    }

    public function test_pending_filter_and_detail_include_the_early_request(): void
    {
        [, $id] = $this->submit();
        $this->admin();
        $this->getJson('/api/v1/admin/attendance?early_status=pending')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.early_status', 'pending');
        $this->getJson('/api/v1/admin/attendance?early_status=approved')->assertOk()->assertJsonPath('meta.total', 0);
        $this->get('/admin/it/attendance/'.$id)->assertOk()->assertSee('early-review-form')->assertSee('data-early-url');
    }

    public function test_invalid_decisions_and_inconsistent_evidence_cannot_change_recognized_time(): void
    {
        [, $id] = $this->submit();
        $this->admin();
        $url = '/api/v1/admin/attendance/'.$id.'/early-review';
        $input = $this->decision($id);
        $this->postJson($url, array_replace($input, ['decision' => 'cancelled']))->assertUnprocessable()->assertJsonValidationErrors('decision');
        $this->postJson($url, array_replace($input, ['notes' => str_repeat('a', 1001)]))->assertUnprocessable()->assertJsonValidationErrors('notes');
        DB::table('early_attendance_requests')->where('work_session_id', $id)->update(['requested_start_at' => '2026-11-30 21:00:00.123456']);
        $this->postJson($url, $this->decision($id))->assertUnprocessable();
        $this->assertDatabaseHas('work_sessions', ['id' => $id, 'recognized_start_at' => '2026-11-30 22:30:00.000000']);
        $this->assertDatabaseHas('early_attendance_requests', ['work_session_id' => $id, 'status' => 'pending']);
        $this->assertDatabaseCount('attendance_revisions', 0);
    }

    public function test_cancelled_sessions_and_an_end_before_the_requested_start_cannot_be_approved(): void
    {
        [, $id] = $this->submit();
        $this->admin();
        DB::table('work_sessions')->where('id', $id)->update(['status' => 'cancelled']);
        $this->getJson('/api/v1/admin/attendance/'.$id)->assertOk()->assertJsonPath('data.early_actions.can_review', false);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/early-review', $this->decision($id))->assertUnprocessable();
        DB::table('work_sessions')->where('id', $id)->update(['status' => 'completed', 'recognized_end_at' => '2026-11-30 21:59:59.123456']);
        $this->postJson('/api/v1/admin/attendance/'.$id.'/early-review', $this->decision($id))->assertUnprocessable();
        $this->assertDatabaseCount('attendance_revisions', 0);
        $this->assertDatabaseHas('early_attendance_requests', ['work_session_id' => $id, 'status' => 'pending']);
    }
}
