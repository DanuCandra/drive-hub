<?php

namespace Tests\Feature;

use App\Models\Passenger;
use App\Models\User;
use Database\Seeders\DevelopmentSeeder;
use Database\Seeders\ScenarioSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PortalOverviewTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-11-27 12:00:00 Asia/Jakarta');
    }

    public function test_overview_requires_an_active_mobile_role(): void
    {
        $this->getJson('/api/v1/portal/overview')->assertUnauthorized();
        foreach (['ga', 'it'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->getJson('/api/v1/portal/overview')->assertForbidden();
        }
        $this->flushSession();
        $this->actingAs(User::factory()->driver()->create(['is_active' => false]));
        $this->getJson('/api/v1/portal/overview')->assertUnauthorized();
    }

    public function test_empty_driver_overview_uses_real_defaults_and_does_not_create_an_attendance(): void
    {
        $this->seed(DevelopmentSeeder::class);
        $this->actingAs(User::where('nik', 'DRV001')->firstOrFail());
        $this->getJson('/api/v1/portal/overview?driver_id=2')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.service_date', '2026-11-27')
            ->assertJsonPath('data.profile.driver.default_vehicle.plate_number', 'H 1699 PQ')
            ->assertJsonCount(3, 'data.profile.driver.default_passengers')
            ->assertJsonPath('data.attendance', null)->assertJsonCount(0, 'data.services')
            ->assertJsonPath('data.actions_available', false)
            ->assertJsonMissingPath('data.password')->assertJsonMissingPath('data.profile.email');
        $this->assertDatabaseCount('work_sessions', 0);
        $this->assertDatabaseCount('service_events', 0);
    }

    public function test_driver_sees_own_open_session_across_midnight_without_using_confirmation_as_attendance(): void
    {
        $this->seed(ScenarioSeeder::class);
        $this->actingAs(User::where('nik', 'DRV011')->firstOrFail());
        $response = $this->getJson('/api/v1/portal/overview')->assertOk()
            ->assertJsonPath('data.attendance.service_date', '2026-11-26')
            ->assertJsonPath('data.attendance.status', 'open')
            ->assertJsonPath('data.attendance.clock_out_at', null)
            ->assertJsonPath('data.attendance.duration_minutes', null)
            ->assertJsonCount(1, 'data.services');
        $this->assertNotNull($response->json('data.attendance.clock_in_at'));
        $this->assertNotNull($response->json('data.services.0.boarded_at'));
        $this->assertNotSame($response->json('data.attendance.start_at'), $response->json('data.services.0.boarded_at'));
        $this->assertNotContains('USR001', array_column($response->json('data.services'), 'user_nik'));
    }

    public function test_user_only_sees_own_phase_and_never_driver_work_times_notes_or_other_user(): void
    {
        $this->seed(ScenarioSeeder::class);
        $this->actingAs(User::where('nik', 'USR006')->firstOrFail());
        $profile = Passenger::where('user_id', auth()->id())->firstOrFail();
        $session = DB::table('work_sessions')->join('work_session_services as s', 's.work_session_id', '=', 'work_sessions.id')
            ->where('s.passenger_id', $profile->id)->where('s.phase', 'return')->select('work_sessions.id')->firstOrFail();
        DB::table('work_sessions')->where('id', $session->id)->update(['service_date' => '2026-11-27']);
        $response = $this->getJson('/api/v1/portal/overview?passenger_id=1')->assertOk()
            ->assertJsonPath('data.attendance', null)->assertJsonCount(1, 'data.services')
            ->assertJsonPath('data.services.0.phase', 'return')->assertJsonPath('data.services.0.user_name', 'Agus')
            ->assertJsonMissingPath('data.services.0.notes')->assertJsonMissingPath('data.services.0.recognized_start_at')
            ->assertJsonMissingPath('data.services.0.latitude');
        $this->assertNotNull($response->json('data.services.0.dropped_off_at'));
    }

    public function test_missing_profile_is_returned_as_unconfigured_without_fake_defaults(): void
    {
        $this->actingAs(User::factory()->driver()->create());
        $this->getJson('/api/v1/portal/overview')->assertOk()->assertJsonPath('data.profile.driver', null)
            ->assertJsonPath('data.attendance', null)->assertJsonCount(0, 'data.services');
    }

    public function test_cancelled_and_other_drivers_sessions_are_not_projected(): void
    {
        $this->seed(ScenarioSeeder::class);
        $actor = User::where('nik', 'DRV011')->firstOrFail();
        DB::table('work_sessions')->where('driver_id', $actor->driver->id)->update(['status' => 'cancelled']);
        $this->actingAs($actor);
        $this->getJson('/api/v1/portal/overview')->assertOk()->assertJsonPath('data.attendance', null)->assertJsonCount(0, 'data.services');
    }

    public function test_old_v5_write_and_read_endpoints_are_retired_without_mutation(): void
    {
        $this->actingAs(User::factory()->driver()->create());
        $this->getJson('/api/v1/attendance/driver-context')->assertStatus(410);
        $this->postJson('/api/v1/attendance/sessions', ['passenger_id' => 1])->assertStatus(410);
        $this->postJson('/api/v1/attendance/services/1/confirm', [])->assertStatus(410);
        $this->assertDatabaseCount('work_sessions', 0);
        $this->assertDatabaseCount('service_events', 0);
    }
}
