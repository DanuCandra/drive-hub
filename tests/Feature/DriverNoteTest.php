<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DriverNoteTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-11-28 06:00:00 Asia/Jakarta');
    }

    /** @return array{Driver, Passenger, string, string} */
    private function departure(): array
    {
        $driver = Driver::factory()->create();
        $passenger = Passenger::factory()->create();
        Location::factory()->create(['latitude' => 0, 'longitude' => 0]);
        $this->actingAs($driver->user);
        $gps = ['latitude' => 0, 'longitude' => 0, 'accuracy_meters' => 5, 'captured_at' => now('UTC')->format('Y-m-d\TH:i:s.v\Z')];
        $session = $this->postJson('/api/v1/portal/clock-in', $gps + ['idempotency_key' => (string) Str::uuid()])->assertCreated()->json('data.work_session_id');
        $service = $this->postJson('/api/v1/portal/departure/drive-in', $gps + ['idempotency_key' => (string) Str::uuid(), 'work_session_id' => $session, 'passenger_id' => $passenger->id, 'vehicle_id' => $driver->default_vehicle_id, 'origin_type' => 'AST'])->assertCreated()->json('data.id');

        return [$driver, $passenger, $session, $service];
    }

    /** @return array<string, mixed> */
    private function input(string $phase = 'departure', string $body = 'Menunggu User.'): array
    {
        return ['phase' => $phase, 'body' => $body, 'idempotency_key' => (string) Str::uuid()];
    }

    public function test_only_active_driver_accounts_can_write_notes(): void
    {
        $this->postJson('/api/v1/portal/sessions/1/notes', $this->input())->assertUnauthorized();
        foreach (['user', 'ga', 'it'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->postJson('/api/v1/portal/sessions/1/notes', $this->input())->assertForbidden();
        }
        $this->flushSession();
        $this->actingAs(User::factory()->driver()->create(['is_active' => false]));
        $this->postJson('/api/v1/portal/sessions/1/notes', $this->input())->assertUnauthorized();
        $this->assertDatabaseCount('attendance_notes', 0);
    }

    public function test_a_note_is_optional_and_preserves_attendance_and_confirmation_evidence(): void
    {
        [, , $session] = $this->departure();
        $before = DB::table('work_sessions')->find($session);
        $this->assertDatabaseCount('attendance_notes', 0);
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.services.0.can_add_note', true)->assertJsonCount(0, 'data.services.0.notes');
        $response = $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $this->input('departure', "  User belum datang.\r\nMenunggu di lobi.  "))->assertCreated()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.body', "User belum datang.\nMenunggu di lobi.")->assertJsonPath('data.phase', 'departure')->assertJsonPath('data.replayed', false)->assertJsonMissingPath('data.idempotency_key');
        $this->getJson('/api/v1/portal/overview')->assertJsonCount(1, 'data.services.0.notes')->assertJsonPath('data.services.0.notes.0.id', $response->json('data.id'));
        $this->assertEquals($before, DB::table('work_sessions')->find($session));
        $this->assertDatabaseCount('attendance_events', 1);
        $this->assertDatabaseCount('service_events', 1);
        $this->assertDatabaseCount('audit_logs', 3);
    }

    public function test_return_notes_require_a_real_return_service_and_stay_separate(): void
    {
        [, , $session, $service] = $this->departure();
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $this->input('return'))->assertConflict();
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $this->input())->assertCreated();
        $return = (array) DB::table('work_session_services')->find($service);
        unset($return['id']);
        $return['phase'] = 'return';
        $returnId = DB::table('work_session_services')->insertGetId($return);
        $driveIn = (array) DB::table('service_events')->where('work_session_service_id', $service)->first();
        unset($driveIn['id']);
        $driveIn['work_session_service_id'] = $returnId;
        $driveIn['idempotency_key'] = (string) Str::uuid();
        DB::table('service_events')->insert($driveIn);
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $this->input('return', 'Menunggu selesai rapat.'))->assertCreated();
        $response = $this->getJson('/api/v1/portal/overview')->assertOk();
        $services = collect($response->json('data.services'))->keyBy('phase');
        $this->assertSame('Menunggu User.', $services['departure']['notes'][0]['body']);
        $this->assertSame('Menunggu selesai rapat.', $services['return']['notes'][0]['body']);
    }

    public function test_idempotent_retry_never_adds_a_second_note_and_changed_payload_is_a_conflict(): void
    {
        [, , $session] = $this->departure();
        $input = $this->input();
        $first = $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $input)->assertCreated();
        $this->travel(5)->minutes();
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $input)->assertOk()->assertJsonPath('data.replayed', true)->assertJsonPath('data.id', $first->json('data.id'))->assertJsonPath('data.created_at', $first->json('data.created_at'));
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', array_replace($input, ['body' => 'Berbeda']))->assertConflict();
        $this->assertDatabaseCount('attendance_notes', 1);
        $this->assertDatabaseCount('audit_logs', 3);
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $this->input('departure', 'User sudah datang.'))->assertCreated();
        $this->assertDatabaseCount('attendance_notes', 2);
    }

    public function test_other_driver_cannot_write_or_replay_another_session_note(): void
    {
        [, , $session] = $this->departure();
        $input = $this->input();
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $input)->assertCreated();
        $this->flushSession();
        $this->actingAs(Driver::factory()->create()->user);
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $input)->assertNotFound();
        $this->getJson('/api/v1/portal/overview')->assertJsonCount(0, 'data.services');
        $this->assertDatabaseCount('attendance_notes', 1);
    }

    public function test_user_overview_never_exposes_driver_notes(): void
    {
        [, $passenger, $session] = $this->departure();
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $this->input())->assertCreated();
        $this->flushSession();
        $this->actingAs($passenger->user);
        $this->getJson('/api/v1/portal/overview')->assertOk()->assertJsonCount(1, 'data.services')->assertJsonMissingPath('data.services.0.notes')->assertJsonMissingPath('data.services.0.can_add_note');
    }

    public function test_blank_oversized_or_forged_notes_are_rejected(): void
    {
        [, , $session] = $this->departure();
        foreach (['', "\n\t ", str_repeat('A', 2001)] as $body) {
            $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $this->input('departure', $body))->assertUnprocessable()->assertJsonValidationErrors('body');
        }
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $this->input('general'))->assertUnprocessable()->assertJsonValidationErrors('phase');
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $this->input() + ['author_user_id' => 999, 'created_at' => '2000-01-01', 'recognized_start_at' => '2000-01-01'])->assertUnprocessable()->assertJsonValidationErrors(['author_user_id', 'created_at', 'recognized_start_at']);
        $this->assertDatabaseCount('attendance_notes', 0);
    }

    public function test_driver_can_explain_a_completed_session_but_not_a_cancelled_session(): void
    {
        [, , $session] = $this->departure();
        DB::table('work_sessions')->where('id', $session)->update(['status' => 'completed']);
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $this->input())->assertCreated();
        DB::table('work_sessions')->where('id', $session)->update(['status' => 'cancelled']);
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $this->input())->assertConflict();
        $this->assertDatabaseCount('attendance_notes', 1);
    }

    public function test_note_requires_manual_clock_in_and_drive_in(): void
    {
        [, , $session, $service] = $this->departure();
        DB::table('service_events')->where('work_session_service_id', $service)->delete();
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $this->input())->assertConflict();
        DB::table('attendance_events')->where('work_session_id', $session)->delete();
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $this->input())->assertConflict();
        $this->assertDatabaseCount('attendance_notes', 0);
    }

    public function test_note_and_audit_commit_together(): void
    {
        [, , $session] = $this->departure();
        AuditLog::creating(function (): void {
            throw new \RuntimeException('Audit unavailable');
        });
        try {
            $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', $this->input())->assertServerError();
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertDatabaseCount('attendance_notes', 0);
        $this->assertDatabaseCount('audit_logs', 2);
    }
}
