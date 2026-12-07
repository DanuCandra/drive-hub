<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use App\Models\WorkSession;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ActiveWorkSessionTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string ENDPOINT = '/api/v1/admin/services';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    public function test_only_open_sessions_are_listed_and_previous_days_follow_wib(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-05 00:05:00', 'Asia/Jakarta'));
        $driver = Driver::factory()->create();
        Location::factory()->create(['name' => 'AST 1']);
        $clockIn = $this->actingAs($driver->user)->postJson('/api/v1/portal/clock-in', [
            'latitude' => -6.9, 'longitude' => 110.4, 'accuracy_meters' => 8,
            'captured_at' => now('UTC')->subSecond()->format('Y-m-d\TH:i:s.v\Z'),
            'idempotency_key' => Str::uuid()->toString(),
        ])->assertCreated()->json('data');
        $older = WorkSession::factory()->create([
            'service_date' => '2026-12-04', 'recognized_start_at' => '2026-12-04 03:10:00',
        ]);
        $this->assign($older);
        WorkSession::factory()->create([
            'service_date' => '2026-12-04', 'recognized_start_at' => '2026-12-04 02:00:00',
            'recognized_end_at' => '2026-12-04 10:00:00', 'recognized_duration_minutes' => 480,
        ]);

        $this->flushSession();
        $this->actingAs(User::factory()->it()->create())->getJson(self::ENDPOINT)
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', (string) $older->id)
            ->assertJsonPath('data.0.needs_review', true)
            ->assertJsonPath('data.0.status', 'waiting')
            ->assertJsonPath('data.0.clock_out_by', 'Security')
            ->assertJsonPath('data.1.id', $clockIn['id'])
            ->assertJsonPath('data.1.needs_review', false)
            ->assertJsonPath('data.1.status', 'working')
            ->assertJsonPath('data.1.clock_in_at', '2026-12-04T17:05:00.000000Z')
            ->assertJsonPath('data.1.clock_in_location', 'AST 1')
            ->assertJsonPath('data.1.plate_number', null)
            ->assertJsonMissingPath('data.1.latitude');
    }

    public function test_only_current_return_selection_sets_the_recipient_and_vehicle(): void
    {
        $session = WorkSession::factory()->create();
        $previousVehicle = $session->driver->defaultVehicle;
        $this->assign($session, superseded: true);
        $passenger = Passenger::factory()->create();
        $this->assign($session, $passenger);
        $previousVehicle->update(['model' => 'Model di master diubah setelah Drive In']);

        $this->actingAs(User::factory()->it()->create())->getJson(self::ENDPOINT)
            ->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'waiting')
            ->assertJsonPath('data.0.destination', 'MESS')
            ->assertJsonPath('data.0.clock_out_by', $passenger->user->name)
            ->assertJsonPath('data.0.vehicle_model', 'Mobil saat Drive In')
            ->assertJsonPath('data.0.plate_number', $previousVehicle->plate_number);
    }

    public function test_clock_out_removes_an_open_session_from_monitoring(): void
    {
        $session = WorkSession::factory()->create(['recognized_start_at' => now('UTC')->subHour()]);
        $assignment = $this->assign($session);
        $location = Location::factory()->create(['type' => 'AST']);
        $it = User::factory()->it()->create();
        $security = User::factory()->security()->create();

        $this->actingAs($it)->getJson(self::ENDPOINT)->assertOk()->assertJsonCount(1, 'data');
        $this->flushSession();
        $this->actingAs($security)->postJson('/api/v1/admin/security/clock-out', [
            'assignment_id' => (string) $assignment,
            'location_id' => (string) $location->id,
            'idempotency_key' => Str::uuid()->toString(),
        ])->assertCreated();
        $this->flushSession();
        $this->actingAs($it)->getJson(self::ENDPOINT)->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_ga_access_follows_the_menu_grant_and_details_require_attendance_access(): void
    {
        $this->actingAs(User::factory()->ga()->create());
        $this->get('/admin/ga/services')->assertNotFound();
        $this->getJson(self::ENDPOINT)->assertForbidden();
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'services.view', 'created_at' => now(), 'updated_at' => now()]);

        $this->get('/admin/ga/services')->assertOk()->assertSee('Sesi Aktif')
            ->assertDontSee('data-detail-url', false);
        $this->getJson(self::ENDPOINT)->assertOk()->assertExactJson(['data' => []]);
        $this->get('/admin/ga/attendance/1?from=services')->assertForbidden();
    }

    #[TestWith(['driver'])]
    #[TestWith(['user'])]
    #[TestWith(['security'])]
    public function test_non_admin_roles_cannot_read_active_sessions(string $role): void
    {
        $this->getJson(self::ENDPOINT)->assertUnauthorized();
        $this->actingAs(User::factory()->create(['role' => $role]))->getJson(self::ENDPOINT)->assertForbidden();
    }

    private function assign(WorkSession $session, ?Passenger $passenger = null, bool $superseded = false): int
    {
        $driver = $session->driver;
        $vehicle = $driver->defaultVehicle;

        return DB::table('return_assignments')->insertGetId([
            'work_session_id' => $session->id,
            'destination_type' => $passenger ? 'MESS' : 'AST',
            'passenger_id' => $passenger?->id,
            'vehicle_id' => $vehicle->id,
            'selected_by_user_id' => $driver->user_id,
            'idempotency_key' => Str::uuid()->toString(),
            'selected_at' => $session->recognized_start_at->addMinute()->format('Y-m-d H:i:s.u'),
            'superseded_at' => $superseded ? $session->recognized_start_at->addMinutes(2)->format('Y-m-d H:i:s.u') : null,
            'selection_snapshot' => json_encode([
                'driver_name' => $driver->user->name,
                'user_name' => $passenger?->user->name,
                'model' => 'Mobil saat Drive In',
                'plate_number' => $vehicle->plate_number,
            ], JSON_THROW_ON_ERROR),
        ]);
    }
}
