<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkSession;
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

        return WorkSession::factory()->for($driver)->create(array_replace([
            'service_date' => $date,
            'recognized_start_at' => $start, 'recognized_end_at' => $status === 'completed' ? $start->addHours(11) : null,
            'recognized_duration_minutes' => $status === 'completed' ? 660 : null,
        ], $values))->id;
    }

    private function recordEvent(int $session, User $actor, Location $location, string $event, string $time, ?int $assignment = null, ?string $name = null): void
    {
        $gps = $actor->role !== 'security';
        DB::table('attendance_events')->insert([
            'work_session_id' => $session, 'recorded_by_user_id' => $actor->id,
            'return_assignment_id' => $assignment, 'actor_role' => $actor->role, 'event_type' => $event,
            'location_id' => $location->id, 'location_name' => $name ?? $location->name,
            'location_type' => $location->type, 'location_source' => $gps ? 'gps' : 'master',
            'idempotency_key' => Str::uuid()->toString(), 'recorded_at' => $time, 'received_at' => $time,
            'latitude' => $location->latitude, 'longitude' => $location->longitude,
            'accuracy_meters' => $gps ? 5 : null, 'location_captured_at' => $gps ? $time : null,
            'distance_meters' => $gps ? 0 : null, 'radius_meters_snapshot' => $location->radius_meters,
            'created_at' => $time,
        ]);
    }

    private function assignReturn(int $session, Driver $driver, Vehicle $vehicle, string $selectedAt, ?Passenger $passenger = null, ?string $supersededAt = null): int
    {
        return DB::table('return_assignments')->insertGetId([
            'work_session_id' => $session,
            'selected_by_user_id' => $driver->user_id,
            'vehicle_id' => $vehicle->id,
            'destination_type' => $passenger ? 'MESS' : 'AST',
            'passenger_id' => $passenger?->id,
            'selected_at' => $selectedAt,
            'superseded_at' => $supersededAt,
            'idempotency_key' => Str::uuid()->toString(),
            'selection_snapshot' => json_encode($vehicle->only(['brand', 'model', 'plate_number']), JSON_THROW_ON_ERROR),
        ]);
    }

    public function test_endpoints_require_active_admin_and_attendance_view_permission(): void
    {
        foreach (['/api/v1/admin/attendance', '/api/v1/admin/attendance/drivers', '/api/v1/admin/attendance/options/vehicles', '/api/v1/admin/attendance/options/locations'] as $url) {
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

    public function test_ga_with_only_attendance_view_can_find_filter_options_but_loses_access_after_revocation(): void
    {
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'attendance.view', 'created_at' => now(), 'updated_at' => now()]);
        $driver = Driver::factory()->create();
        $vehicle = Vehicle::factory()->create(['model' => 'Innova', 'plate_number' => 'H 4321 DH']);
        $location = Location::factory()->create(['name' => 'Pos Timur', 'code' => 'EAST']);
        $this->actingAs(User::factory()->ga()->create());
        $this->get('/admin/ga/attendance')->assertOk()->assertSee('id="admin-attendance"', false);
        $this->getJson('/api/v1/admin/attendance')->assertOk();
        $this->getJson('/api/v1/admin/attendance/drivers?q='.$driver->user->nik)->assertOk()->assertJsonPath('data.0.id', (string) $driver->id);
        $this->getJson('/api/v1/admin/attendance/options/vehicles?q=H4321DH')->assertOk()
            ->assertExactJson(['data' => [['id' => (string) $vehicle->id, 'text' => 'Innova · H 4321 DH']], 'meta' => ['has_more' => false]]);
        $this->getJson('/api/v1/admin/attendance/options/locations?q=Timur')->assertOk()
            ->assertExactJson(['data' => [['id' => (string) $location->id, 'text' => 'Pos Timur · EAST']], 'meta' => ['has_more' => false]]);
        $this->getJson('/api/v1/master/drivers')->assertForbidden();
        $this->getJson('/api/v1/master/vehicles')->assertForbidden();
        $this->getJson('/api/v1/master/locations')->assertForbidden();
        DB::table('role_permissions')->where('ability', 'attendance.view')->delete();
        $this->getJson('/api/v1/admin/attendance')->assertForbidden();
        $this->getJson('/api/v1/admin/attendance/drivers')->assertForbidden();
        $this->getJson('/api/v1/admin/attendance/options/vehicles')->assertForbidden();
        $this->getJson('/api/v1/admin/attendance/options/locations')->assertForbidden();
        $this->get('/admin/ga/attendance')->assertNotFound();
    }

    public function test_date_driver_and_status_filters_are_combined_and_keep_missing_values_null(): void
    {
        $driver = Driver::factory()->create();
        $selected = $this->createWorkSession($driver, '2026-11-29');
        $this->createWorkSession($driver, '2026-11-30', 'completed');
        $this->createWorkSession(Driver::factory()->create(), '2026-11-29');
        $this->createWorkSession($driver, '2026-10-31', 'completed');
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
        $ast = Location::factory()->create(['name' => 'Nama master baru']);
        $mess = Location::factory()->mess()->create();
        $passenger = Passenger::factory()->create();
        $assignment = $this->assignReturn($id, $driver, $driver->defaultVehicle, '2026-11-30 16:45:00', $passenger);
        $this->recordEvent($id, $driver->user, $ast, 'clock_in', '2026-11-29 22:15:00', name: 'AST awal');
        $this->recordEvent($id, $passenger->user, $mess, 'clock_out', '2026-11-30 17:00:59', $assignment, 'MESS tujuan');
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/admin/attendance?date_from=2026-11-30&date_to=2026-11-30')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.service_date', '2026-11-30')
            ->assertJsonPath('data.0.start_at', '2026-11-29T22:30:00.000000Z')->assertJsonPath('data.0.clock_in_at', '2026-11-29T22:15:00.000000Z')
            ->assertJsonPath('data.0.end_at', '2026-11-30T17:00:59.000000Z')->assertJsonPath('data.0.duration_minutes', 1110)
            ->assertJsonPath('data.0.clock_in_location', 'AST awal')->assertJsonPath('data.0.clock_out_location', 'MESS tujuan')
            ->assertJsonPath('data.0.destination', 'MESS')
            ->assertJsonMissingPath('data.0.latitude')->assertJsonMissingPath('data.0.password');
        $this->getJson('/api/v1/admin/attendance?date_from=2026-12-01&date_to=2026-12-01')->assertJsonCount(0, 'data');
        $this->assertDatabaseCount('attendance_events', 2);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_filters_use_the_current_drive_in_and_either_recorded_location(): void
    {
        $driver = Driver::factory()->create();
        $vehicle = Vehicle::factory()->create(['model' => 'Innova Lama', 'plate_number' => 'H 9988 RD']);
        $ast = Location::factory()->create();
        $mess = Location::factory()->mess()->create();
        $session = $this->createWorkSession($driver, '2026-11-30', 'completed');
        $this->createWorkSession(Driver::factory()->create());
        $this->assignReturn($session, $driver, $driver->defaultVehicle, '2026-11-30 09:00:00', Passenger::factory()->create(), '2026-11-30 09:15:00');
        $assignment = $this->assignReturn($session, $driver, $vehicle, '2026-11-30 09:15:00');
        $this->recordEvent($session, $driver->user, $mess, 'clock_in', '2026-11-29 23:00:00');
        $this->recordEvent($session, User::factory()->security()->create(), $ast, 'clock_out', '2026-11-30 10:00:00', $assignment);
        $vehicle->update(['model' => 'Innova Baru', 'plate_number' => 'H 2345 DB']);

        $this->actingAs(User::factory()->it()->create());
        $filter = ['vehicle_id' => $vehicle->id, 'destination' => 'AST', 'status' => 'completed', 'driver_id' => $driver->id];
        foreach ([$ast, $mess] as $location) {
            $this->getJson('/api/v1/admin/attendance?'.http_build_query($filter + ['location_id' => $location->id]))
                ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('meta.unfiltered_total', 2)
                ->assertJsonPath('data.0.id', (string) $session)
                ->assertJsonPath('data.0.destination', 'AST')
                ->assertJsonPath('data.0.vehicle.plate_number', 'H 9988 RD')
                ->assertJsonPath('data.0.vehicle.model', 'Innova Lama');
        }
        $this->getJson('/api/v1/admin/attendance?vehicle_id='.$driver->default_vehicle_id)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/attendance?destination=MESS')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/attendance?'.http_build_query(['q' => '9988 RD']))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/attendance?'.http_build_query(['q' => '2345 DB']))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/admin/attendance?status=open')->assertOk()->assertJsonPath('data.0.vehicle', null);
    }

    public function test_zero_and_long_durations_are_not_recomputed(): void
    {
        $driver = Driver::factory()->create();
        $this->createWorkSession($driver, '2026-11-28', 'completed', ['recognized_duration_minutes' => 0, 'recognized_end_at' => '2026-11-27 23:00:00']);
        $this->createWorkSession($driver, '2026-11-29', 'completed', ['recognized_duration_minutes' => 1567, 'recognized_end_at' => '2026-11-30 01:07:00']);
        $this->createWorkSession($driver, '2026-11-30');
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/admin/attendance?sort=duration_minutes&direction=desc&status=completed')
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.duration_minutes', 1567)->assertJsonPath('data.1.duration_minutes', 0);
    }

    public function test_pagination_and_search_are_server_side_and_ordering_is_stable(): void
    {
        $driver = Driver::factory()->create();
        for ($day = 1; $day <= 12; $day++) {
            $this->createWorkSession($driver, sprintf('2026-11-%02d', $day), 'completed');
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
        foreach ([['date_from' => 'bad'], ['date_from' => ''], ['date_to' => '2026-10-01'], ['driver_id' => 99999], ['vehicle_id' => 99999], ['location_id' => 99999], ['destination' => 'anything'], ['status' => 'cancelled'], ['per_page' => 99999], ['page' => 0], ['direction' => 'sideways'], ['sort' => 'password'], ['q' => str_repeat('a', 101)]] as $input) {
            $this->getJson('/api/v1/admin/attendance?'.http_build_query($input))->assertUnprocessable()->assertJsonValidationErrors(array_key_first($input));
        }
        $this->getJson('/api/v1/admin/attendance/drivers?page=0')->assertUnprocessable();
        $this->getJson('/api/v1/admin/attendance/options/vehicles?page=0')->assertUnprocessable();
        $this->getJson('/api/v1/admin/attendance/options/locations?q='.str_repeat('a', 101))->assertUnprocessable();
    }
}
