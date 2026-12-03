<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Location;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AdminAttendanceTest extends TestCase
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

    /** @param array<string, mixed> $values */
    private function createWorkSession(Driver $driver, string $date = '2026-11-30', string $status = 'open', array $values = []): int
    {
        $start = CarbonImmutable::parse($date.' 06:00:00', 'Asia/Jakarta')->utc();

        return DB::table('work_sessions')->insertGetId(array_replace([
            'driver_id' => $driver->id, 'service_date' => $date, 'timezone' => 'Asia/Jakarta',
            'status' => $status, 'review_status' => 'clear', 'created_by_user_id' => $driver->user_id,
            'recognized_start_at' => $start, 'recognized_end_at' => $status === 'completed' ? $start->addHours(11) : null,
            'recognized_duration_minutes' => $status === 'completed' ? 660 : null,
            'lock_version' => 1, 'created_at' => now('UTC'), 'updated_at' => now('UTC'),
        ], $values));
    }

    public function test_endpoints_require_active_admin_and_attendance_view_permission(): void
    {
        foreach (['/api/v1/admin/attendance', '/api/v1/admin/attendance/drivers'] as $url) {
            $this->getJson($url)->assertUnauthorized();
            foreach (['driver', 'user', 'ga'] as $role) {
                $this->flushSession();
                $this->actingAs(User::factory()->create(['role' => $role]));
                $this->getJson($url)->assertForbidden();
            }
            $this->flushSession();
            $this->actingAs(User::factory()->it()->create(['is_active' => false]));
            $this->getJson($url)->assertUnauthorized();
            auth()->forgetGuards();
            $this->flushSession();
        }
    }

    public function test_it_can_open_the_vuexy_page_and_empty_list_does_not_create_records(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $this->get('/admin/it/attendance')->assertOk()->assertViewIs('admin.workspace')
            ->assertSee('id="admin-attendance"', false)->assertSee('datatables-attendance')->assertDontSee('id="app"', false);
        $this->getJson('/api/v1/admin/attendance')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(0, 'data')->assertJsonPath('meta.total', 0);
        $this->assertDatabaseCount('work_sessions', 0);
        $this->assertDatabaseCount('attendance_events', 0);
    }

    public function test_ga_with_only_attendance_view_can_filter_drivers_but_loses_access_after_revocation(): void
    {
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'attendance.view', 'created_at' => now(), 'updated_at' => now()]);
        $driver = Driver::factory()->create();
        $this->actingAs(User::factory()->ga()->create());
        $this->get('/admin/ga/attendance')->assertOk()->assertSee('id="admin-attendance"', false);
        $this->getJson('/api/v1/admin/attendance')->assertOk();
        $this->getJson('/api/v1/admin/attendance/drivers?q='.$driver->user->nik)->assertOk()->assertJsonPath('data.0.id', (string) $driver->id);
        $this->getJson('/api/v1/master/drivers')->assertForbidden();
        DB::table('role_permissions')->where('ability', 'attendance.view')->delete();
        $this->getJson('/api/v1/admin/attendance')->assertForbidden();
        $this->getJson('/api/v1/admin/attendance/drivers')->assertForbidden();
        $this->get('/admin/ga/attendance')->assertNotFound();
    }

    public function test_date_driver_and_status_filters_are_combined_and_keep_missing_values_null(): void
    {
        $driver = Driver::factory()->create();
        $selected = $this->createWorkSession($driver, '2026-11-29');
        $this->createWorkSession($driver, '2026-11-30', 'completed');
        $this->createWorkSession(Driver::factory()->create(), '2026-11-29');
        $this->createWorkSession($driver, '2026-10-31');
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/admin/attendance?date_from=2026-11-29&date_to=2026-11-30&driver_id='.$driver->id.'&status=open')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('meta.unfiltered_total', 4)
            ->assertJsonPath('data.0.id', (string) $selected)->assertJsonPath('data.0.end_at', null)
            ->assertJsonPath('data.0.duration_minutes', null)->assertJsonPath('data.0.clock_out_location', null);
        $this->getJson('/api/v1/admin/attendance')->assertJsonPath('meta.total', 3);
        $this->assertDatabaseCount('work_sessions', 4);
    }

    public function test_list_preserves_actual_evidence_recognized_times_overnight_date_and_location_snapshots(): void
    {
        $driver = Driver::factory()->create();
        $id = $this->createWorkSession($driver, '2026-11-30', 'completed', ['recognized_start_at' => '2026-11-29 22:30:00', 'recognized_end_at' => '2026-11-30 17:00:59', 'recognized_duration_minutes' => 1110]);
        $location = Location::factory()->create(['name' => 'Nama master baru']);
        foreach (['clock_in' => ['2026-11-29 22:15:00', ['name' => 'AST awal']], 'clock_out' => ['2026-11-30 17:00:59', ['status' => 'inside', 'location' => ['name' => 'MESS tujuan']]]] as $type => [$time, $snapshot]) {
            DB::table('attendance_events')->insert([
                'work_session_id' => $id, 'recorded_by_user_id' => $driver->user_id, 'event_type' => $type,
                'location_id' => $location->id, 'idempotency_key' => (string) Str::uuid(), 'recorded_at' => $time,
                'received_at' => $time, 'latitude' => 0, 'longitude' => 0, 'accuracy_meters' => 5,
                'location_captured_at' => $time, 'distance_meters' => 0, 'radius_meters_snapshot' => 150,
                'location_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR), 'recorded_offline' => false, 'created_at' => $time,
            ]);
        }
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/admin/attendance?date_from=2026-11-30&date_to=2026-11-30')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.service_date', '2026-11-30')
            ->assertJsonPath('data.0.start_at', '2026-11-29T22:30:00.000000Z')->assertJsonPath('data.0.clock_in_at', '2026-11-29T22:15:00.000000Z')
            ->assertJsonPath('data.0.end_at', '2026-11-30T17:00:59.000000Z')->assertJsonPath('data.0.duration_minutes', 1110)
            ->assertJsonPath('data.0.clock_in_location', 'AST awal')->assertJsonPath('data.0.clock_out_location', 'MESS tujuan')
            ->assertJsonPath('data.0.clock_out_location_status', 'inside')
            ->assertJsonMissingPath('data.0.latitude')->assertJsonMissingPath('data.0.password');
        $this->getJson('/api/v1/admin/attendance?date_from=2026-12-01&date_to=2026-12-01')->assertJsonCount(0, 'data');
        $this->assertDatabaseCount('attendance_events', 2);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_zero_and_long_durations_and_cancelled_sessions_are_not_recomputed(): void
    {
        $driver = Driver::factory()->create();
        $this->createWorkSession($driver, '2026-11-28', 'completed', ['recognized_duration_minutes' => 0]);
        $this->createWorkSession($driver, '2026-11-29', 'completed', ['recognized_duration_minutes' => 1567]);
        $this->createWorkSession($driver, '2026-11-30', 'cancelled');
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/admin/attendance?sort=duration_minutes&direction=desc&status=completed')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.duration_minutes', 1567)->assertJsonPath('data.1.duration_minutes', 0);
        $this->getJson('/api/v1/admin/attendance?status=cancelled')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.status', 'cancelled');
    }

    public function test_pagination_and_search_are_server_side_and_ordering_is_stable(): void
    {
        $driver = Driver::factory()->create();
        for ($day = 1; $day <= 12; $day++) {
            $this->createWorkSession($driver, sprintf('2026-11-%02d', $day));
        }
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/admin/attendance?per_page=10&page=2&sort=service_date&direction=asc')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('meta.total', 12)->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('data.0.service_date', '2026-11-11')->assertJsonPath('data.1.service_date', '2026-11-12');
        $this->getJson('/api/v1/admin/attendance?q=not-found')->assertJsonCount(0, 'data')->assertJsonPath('meta.unfiltered_total', 12);
    }

    public function test_search_treats_wildcards_as_literal_text_and_inactive_driver_history_remains_visible(): void
    {
        $driver = Driver::factory()->create(['user_id' => User::factory()->driver()->create(['name' => 'Driver 100% _[!', 'is_active' => false])]);
        $this->createWorkSession($driver);
        $this->createWorkSession(Driver::factory()->create());
        $this->actingAs(User::factory()->it()->create());
        foreach (['%', '_', '[', '!', $driver->user->nik] as $term) {
            $query = http_build_query(['q' => $term]);
            $this->getJson('/api/v1/admin/attendance?'.$query)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.driver.id', (string) $driver->id);
            $this->getJson('/api/v1/admin/attendance/drivers?'.$query)->assertOk()->assertJsonCount(1, 'data');
        }
        $this->getJson('/api/v1/admin/attendance?'.http_build_query(['q' => "%' OR 1=1 --"]))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_invalid_filters_are_rejected_instead_of_silently_broadening_the_list(): void
    {
        $this->actingAs(User::factory()->it()->create());
        foreach ([['date_from' => 'bad'], ['date_from' => ''], ['date_to' => '2026-10-01'], ['driver_id' => 99999], ['status' => 'anything'], ['per_page' => 99999], ['page' => 0], ['direction' => 'sideways'], ['sort' => 'password'], ['q' => str_repeat('a', 101)]] as $input) {
            $this->getJson('/api/v1/admin/attendance?'.http_build_query($input))->assertUnprocessable()->assertJsonValidationErrors(array_key_first($input));
        }
        $this->getJson('/api/v1/admin/attendance/drivers?page=0')->assertUnprocessable();
    }
}
