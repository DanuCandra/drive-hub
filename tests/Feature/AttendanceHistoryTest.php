<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\User;
use App\Models\WorkSession;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AttendanceHistoryTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string PORTAL = '/api/v1/portal/history';

    private const string SECURITY = '/api/v1/admin/security/history';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo('2026-12-04 12:00:00 Asia/Jakarta');
    }

    public function test_driver_sees_only_own_recognized_times_and_locations_for_the_requested_range(): void
    {
        $this->seed(ScenarioSeeder::class);
        $this->actingAs($this->account('DRV006'))->getJson(self::PORTAL)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.day', '2026-12-01')
            ->assertJsonPath('data.0.clock_in_at', '2026-12-01T01:05:00.000000Z')
            ->assertJsonPath('data.0.clock_in_location', 'AST 1')
            ->assertJsonPath('data.0.clock_out_at', '2026-12-01T11:10:00.000000Z')
            ->assertJsonPath('data.0.clock_out_location', null)
            ->assertJsonPath('data.0.corrected', true)->assertJsonPath('data.0.duration_minutes', 605)
            ->assertJsonMissingPath('data.0.latitude')->assertJsonMissingPath('data.0.driver_nik');

        $this->getJson(self::PORTAL.'?start=2026-12-02&end=2026-12-02')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::PORTAL.'?start=2026-12-02&end=2026-12-01')->assertUnprocessable()->assertJsonValidationErrors('end');
    }

    public function test_user_sees_only_current_assignments_and_overnight_closure_uses_the_work_date(): void
    {
        $this->seed(ScenarioSeeder::class);
        $this->actingAs($this->account('USR008'))->getJson(self::PORTAL)->assertOk()->assertJsonCount(0, 'data');

        $this->flushSession();
        $this->actingAs($this->account('USR009'))->getJson(self::PORTAL)->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.driver_name', 'Darto')
            ->assertJsonPath('data.0.clock_out_location', 'MESS Khoo')
            ->assertJsonMissingPath('data.0.clock_in_at')->assertJsonMissingPath('data.0.duration_minutes')
            ->assertJsonMissingPath('data.0.selection_snapshot');

        $this->flushSession();
        $this->actingAs($this->account('USR015'))->getJson(self::PORTAL)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson(self::PORTAL.'?start=2026-11-30&end=2026-11-30')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.day', '2026-11-30')
            ->assertJsonPath('data.0.clock_out_at', '2026-11-30T17:30:00.000000Z');
    }

    public function test_user_history_updates_after_manual_closure_without_inventing_its_location(): void
    {
        $this->seed(ScenarioSeeder::class);
        $this->actingAs($this->account('USR019'))->getJson(self::PORTAL)->assertOk()
            ->assertJsonPath('data.0.clock_out_at', null)->assertJsonPath('data.0.closed_by_admin', false);
        $sessionId = DB::table('return_assignments')->where('passenger_id', $this->account('USR019')->passenger->id)->value('work_session_id');
        WorkSession::findOrFail($sessionId)->update([
            'recognized_end_at' => '2026-12-03 13:00:00', 'recognized_duration_minutes' => 738,
        ]);
        $this->getJson(self::PORTAL)->assertOk()->assertJsonPath('data.0.closed_by_admin', true)
            ->assertJsonPath('data.0.clock_out_location', null);
    }

    public function test_security_history_is_scoped_to_the_operator_and_never_includes_mess_or_admin_closures(): void
    {
        $this->seed(ScenarioSeeder::class);
        $this->getJson(self::SECURITY)->assertUnauthorized();
        $this->actingAs($this->account('DRV001'))->getJson(self::SECURITY)->assertForbidden();
        $this->flushSession();
        $security = $this->account('SEC001');
        $this->actingAs($security)->getJson(self::PORTAL)->assertForbidden();
        $response = $this->getJson(self::SECURITY)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.driver_nik', 'DRV001')->assertJsonPath('data.0.clock_out_location', 'AST 2')
            ->assertJsonPath('data.0.clock_out_at', '2026-12-02T10:27:00.000000Z')
            ->assertJsonMissingPath('data.0.duration_minutes')->assertJsonMissingPath('data.0.latitude');
        $response->assertJsonPath('meta.unfiltered_total', 1);
        $this->getJson(self::SECURITY.'?q=AST+2')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson(self::SECURITY.'?q=Ghofar')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.unfiltered_total', 1);
        $this->get('/admin/security/history')->assertOk()->assertSee('Riwayat Clock Out');
        $this->get('/admin/it/history')->assertForbidden();

        $this->flushSession();
        $this->actingAs(User::factory()->security()->create())->getJson(self::SECURITY)->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_history_pages_are_bounded_and_newest_first(): void
    {
        $driver = User::factory()->driver()->create();
        $profile = Driver::factory()->for($driver)->create();
        foreach (range(1, 9) as $day) {
            WorkSession::factory()->for($profile)->create([
                'service_date' => sprintf('2026-12-%02d', $day),
                'recognized_start_at' => sprintf('2026-12-%02d 01:00:00', $day),
                'recognized_end_at' => sprintf('2026-12-%02d 10:00:00', $day),
                'recognized_duration_minutes' => 540,
            ]);
        }
        $this->actingAs($driver)->getJson(self::PORTAL)->assertOk()->assertJsonCount(7, 'data')
            ->assertJsonPath('data.0.day', '2026-12-09')->assertJsonPath('meta.last_page', 2);
        $this->getJson(self::PORTAL.'?page=2')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.day', '2026-12-02');
    }

    private function account(string $nik): User
    {
        return User::where('nik', $nik)->sole();
    }
}
