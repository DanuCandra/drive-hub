<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Location;
use App\Models\User;
use App\Models\WorkSession;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DriveHubAttendanceCorrectionTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string ENDPOINT = '/api/v1/admin/attendance';

    public function test_it_can_set_a_missing_clock_out_and_preserve_original_clock_in_evidence(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 5)->setTime(16, 55));
        $driver = Driver::factory()->create();
        Location::factory()->create();
        $this->actingAs($driver->user);
        $session = $this->postJson('/api/v1/portal/clock-in', [
            'latitude' => -6.9, 'longitude' => 110.4, 'accuracy_meters' => 8.25,
            'captured_at' => '2026-12-05T16:54:59.000Z', 'idempotency_key' => Str::uuid()->toString(),
        ])->assertCreated()->json('data.id');
        $original = DB::table('attendance_events')->sole();
        $this->travel(30)->minutes();
        $this->flushSession();
        $actor = User::factory()->it()->create();
        $this->actingAs($actor);
        $path = self::ENDPOINT.'/'.$session;
        $before = $this->getJson($path)->assertOk()->json('data');
        $payload = [
            'revision' => $before['correction_actions']['revision'],
            'end_at' => '2026-12-05T17:12:59.000000Z', 'reason' => ' Waktu pulang diperiksa dari catatan pos. ',
        ];

        $this->postJson($path.'/corrections', $payload)->assertCreated()->assertJsonPath('data.recognized.duration_minutes', 17);
        $this->postJson($path.'/corrections', $payload)->assertConflict();
        $this->assertDatabaseCount('attendance_events', 1);
        $this->assertSame((array) $original, (array) DB::table('attendance_events')->sole());
        $this->assertDatabaseHas('work_sessions', [
            'id' => $session, 'service_date' => '2026-12-05', 'recognized_end_at' => '2026-12-05 17:12:59.000000', 'recognized_duration_minutes' => 17,
        ]);
        $this->assertDatabaseHas('attendance_revisions', [
            'work_session_id' => $session, 'before_end_at' => null, 'after_end_at' => '2026-12-05 17:12:59.000000',
            'revised_by_user_id' => $actor->id, 'reason' => 'Waktu pulang diperiksa dari catatan pos.',
        ]);
        $this->assertDatabaseHas('audit_logs', ['actor_user_id' => $actor->id, 'action' => 'attendance.corrected']);
        $this->getJson($path)->assertOk()->assertJsonPath('data.times.actual.end_at', null)
            ->assertJsonPath('data.revisions.0.after.end_at', '2026-12-05T17:12:59.000000Z');
        $this->flushSession();
        $this->actingAs($driver->user)->getJson('/api/v1/portal/clock-in')->assertOk()->assertJsonPath('data.session', null)
            ->assertJsonPath('data.completed_session.duration_minutes', 17);
    }

    public function test_ga_requires_both_permissions_and_can_change_only_clock_in_while_a_session_is_open(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 5)->setTime(10, 0));
        $session = WorkSession::factory()->create(['recognized_start_at' => '2026-12-05 08:00:00']);
        $path = self::ENDPOINT.'/'.$session->id;
        $this->getJson($path)->assertUnauthorized();
        $this->actingAs(User::factory()->ga()->create());
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'attendance.view']);
        $this->getJson($path)->assertOk()->assertJsonPath('data.correction_actions.can_edit', false)->assertJsonPath('data.correction_actions.revision', null);
        $this->postJson($path.'/corrections', [])->assertForbidden();
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'attendance.edit']);
        $revision = $this->getJson($path)->assertOk()->assertJsonPath('data.correction_actions.can_edit', true)->json('data.correction_actions.revision');

        $this->postJson($path.'/corrections', [
            'revision' => $revision, 'start_at' => '2026-12-05T07:45:00Z', 'reason' => 'Jam masuk diperiksa GA.',
        ])->assertCreated()->assertJsonPath('data.recognized.end_at', null)->assertJsonPath('data.recognized.duration_minutes', null);
        $this->assertDatabaseHas('attendance_revisions', ['work_session_id' => $session->id, 'after_end_at' => null,
            'after_start_at' => '2026-12-05 07:45:00.000000']);
        $this->assertNull($session->refresh()->recognized_end_at);
    }

    public function test_validation_rejects_missing_reason_invalid_times_and_future_times_without_recording_a_revision(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 5)->setTime(10, 0));
        $session = WorkSession::factory()->create(['recognized_start_at' => '2026-12-05 08:00:00']);
        $path = self::ENDPOINT.'/'.$session->id;
        $this->actingAs(User::factory()->it()->create());
        $revision = $this->getJson($path)->assertOk()->json('data.correction_actions.revision');

        $this->postJson($path.'/corrections', ['revision' => $revision, 'end_at' => '2026-12-05T09:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $payload = ['revision' => $revision, 'reason' => 'Catatan pos.'];
        $this->postJson($path.'/corrections', $payload + ['end_at' => '2026-12-05T07:59:59Z'])->assertUnprocessable()->assertJsonValidationErrors('end_at');
        $this->postJson($path.'/corrections', $payload + ['end_at' => '2026-12-05T11:01:00Z'])->assertUnprocessable()->assertJsonValidationErrors('end_at');
        $this->postJson($path.'/corrections', $payload + ['start_at' => '2026-12-05T08:00:00Z'])->assertOk()->assertJsonPath('data.changed', false);
        $this->assertDatabaseCount('attendance_revisions', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_latest_schema_attendance_can_be_searched_by_driver_and_status(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 5)->setTime(10, 0));
        $driver = Driver::factory()->for(User::factory()->driver()->state(['name' => 'Agus Suparno']), 'user')->create();
        $open = WorkSession::factory()->for($driver)->create(['recognized_start_at' => '2026-12-05 08:00:00']);
        WorkSession::factory()->for($driver)->create([
            'recognized_start_at' => '2026-12-05 06:00:00', 'recognized_end_at' => '2026-12-05 07:00:00', 'recognized_duration_minutes' => 60,
        ]);

        $this->actingAs(User::factory()->it()->create())->getJson(self::ENDPOINT.'?q=Suparno&status=open')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', (string) $open->id)
            ->assertJsonPath('data.0.driver.name', 'Agus Suparno')->assertJsonPath('data.0.status', 'open');
    }
}
