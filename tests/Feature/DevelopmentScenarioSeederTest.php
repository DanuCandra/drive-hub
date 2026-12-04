<?php

namespace Tests\Feature;

use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DevelopmentScenarioSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-12-04 12:00:00 Asia/Jakarta');
    }

    public function test_security_in_ast_and_selected_user_in_mess_have_distinct_location_evidence(): void
    {
        $this->seed(ScenarioSeeder::class);

        $ast = $this->sessionForDriver('DRV001');
        $this->assertDatabaseHas('attendance_events', [
            'work_session_id' => $ast->id, 'event_type' => 'clock_in', 'location_name' => 'AST 1', 'location_source' => 'gps',
        ]);
        $this->assertDatabaseHas('attendance_events', [
            'work_session_id' => $ast->id, 'event_type' => 'clock_out', 'actor_role' => 'security',
            'location_name' => 'AST 2', 'location_source' => 'master', 'accuracy_meters' => null, 'distance_meters' => null,
        ]);
        $this->assertSame(615, (int) $ast->recognized_duration_minutes);

        $mess = $this->sessionForDriver('DRV003');
        $recipient = DB::table('users')->where('nik', 'USR005')->value('id');
        $this->assertDatabaseHas('attendance_events', [
            'work_session_id' => $mess->id, 'event_type' => 'clock_out', 'recorded_by_user_id' => $recipient,
            'actor_role' => 'user', 'location_name' => 'MESS Khoo', 'location_source' => 'gps', 'accuracy_meters' => 8,
        ]);
        $this->assertSame(700, (int) $mess->recognized_duration_minutes);
    }

    public function test_reassignment_and_overnight_sessions_preserve_history_and_clock_in_date(): void
    {
        $this->seed(ScenarioSeeder::class);

        $reassigned = $this->sessionForDriver('DRV005');
        $assignments = DB::table('return_assignments as a')->join('passengers as p', 'p.id', '=', 'a.passenger_id')
            ->join('users as u', 'u.id', '=', 'p.user_id')->where('a.work_session_id', $reassigned->id)->orderBy('a.selected_at')
            ->get(['a.id', 'a.superseded_at', 'u.nik', 'u.id as user_id']);
        $this->assertSame(['USR008', 'USR009'], $assignments->pluck('nik')->all());
        $this->assertNotNull($assignments[0]->superseded_at);
        $this->assertNull($assignments[1]->superseded_at);
        $this->assertDatabaseHas('attendance_events', [
            'work_session_id' => $reassigned->id, 'event_type' => 'clock_out',
            'return_assignment_id' => $assignments[1]->id, 'recorded_by_user_id' => $assignments[1]->user_id,
        ]);

        $overnight = $this->sessionForDriver('DRV010');
        $this->assertSame('2026-11-30', $overnight->service_date);
        $this->assertSame('2026-11-30 17:30:00.000000', $overnight->recognized_end_at);
        $this->assertSame(570, (int) $overnight->recognized_duration_minutes);
    }

    public function test_correction_preserves_original_clock_in_and_records_reason_without_clock_out_event(): void
    {
        $this->seed(ScenarioSeeder::class);

        $corrected = $this->sessionForDriver('DRV006');
        $this->assertDatabaseHas('attendance_events', [
            'work_session_id' => $corrected->id, 'event_type' => 'clock_in', 'recorded_at' => '2026-12-01 01:16:00.000000',
        ]);
        $this->assertDatabaseMissing('attendance_events', ['work_session_id' => $corrected->id, 'event_type' => 'clock_out']);
        $this->assertDatabaseHas('attendance_revisions', [
            'work_session_id' => $corrected->id, 'before_end_at' => null, 'after_end_at' => '2026-12-01 11:10:00.000000',
            'reason' => 'Jam masuk dan jam pulang ditetapkan setelah GA memeriksa catatan pos.',
        ]);
        $this->assertDatabaseHas('audit_logs', ['subject_id' => $corrected->id, 'action' => 'attendance.corrected', 'actor_role' => 'ga']);
        $this->assertSame(605, (int) $corrected->recognized_duration_minutes);
    }

    public function test_scenarios_leave_today_free_and_are_repeatable_without_sending_reports(): void
    {
        Mail::fake();
        Queue::fake();
        $this->seed(ScenarioSeeder::class);

        $this->travelTo('2026-12-05 12:00:00 Asia/Jakarta');
        $this->seed(ScenarioSeeder::class);

        $this->assertDatabaseCount('work_sessions', 8);
        $this->assertDatabaseCount('return_assignments', 8);
        $this->assertDatabaseCount('attendance_events', 12);
        $this->assertDatabaseCount('attendance_revisions', 1);
        $this->assertSame(3, DB::table('work_sessions')->whereNull('recognized_end_at')->count());
        $this->assertDatabaseMissing('work_sessions', ['service_date' => '2026-12-04']);
        $this->assertDatabaseCount('report_runs', 0);
        $this->assertDatabaseCount('report_deliveries', 0);
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    private function sessionForDriver(string $nik): object
    {
        return DB::table('work_sessions as s')->join('drivers as d', 'd.id', '=', 's.driver_id')
            ->join('users as u', 'u.id', '=', 'd.user_id')->where('u.nik', $nik)->sole(['s.*']);
    }
}
