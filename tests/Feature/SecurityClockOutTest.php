<?php

namespace Tests\Feature;

use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use App\Models\WorkSession;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityClockOutTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string ENDPOINT = '/api/v1/admin/security/clock-out';

    private function assign(WorkSession $session, ?Passenger $passenger = null): int
    {
        $driver = $session->driver;
        $vehicle = $driver->defaultVehicle;

        return DB::table('return_assignments')->insertGetId([
            'work_session_id' => $session->id, 'destination_type' => $passenger ? 'MESS' : 'AST',
            'passenger_id' => $passenger?->id, 'vehicle_id' => $vehicle->id, 'selected_by_user_id' => $driver->user_id,
            'idempotency_key' => Str::uuid()->toString(), 'selected_at' => now('UTC')->subMinute()->format('Y-m-d H:i:s.u'),
            'selection_snapshot' => json_encode([
                'driver_name' => $driver->user->name, 'plate_number' => $vehicle->plate_number,
                'brand' => $vehicle->brand, 'model' => $vehicle->model,
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    private function requestBody(int $assignmentId, Location $location): array
    {
        return ['assignment_id' => (string) $assignmentId, 'location_id' => (string) $location->id, 'idempotency_key' => Str::uuid()->toString()];
    }

    public function test_security_sees_only_active_ast_assignments_and_ast_locations(): void
    {
        $this->freezeSecond();
        $session = WorkSession::factory()->create();
        $active = $this->assign($session);
        $this->assign(WorkSession::factory()->create(), Passenger::factory()->create());
        $reassigned = $this->assign(WorkSession::factory()->create());
        DB::table('return_assignments')->where('id', $reassigned)->update(['superseded_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
        $this->assign(WorkSession::factory()->create([
            'recognized_start_at' => now('UTC')->subHours(2), 'recognized_end_at' => now('UTC')->subHour(), 'recognized_duration_minutes' => 60,
        ]));
        WorkSession::factory()->create();
        $ast = Location::factory()->create(['name' => 'AST 2']);

        $this->actingAs(User::factory()->security()->create())->getJson(self::ENDPOINT)->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonCount(1, 'data.assignments')
            ->assertJsonPath('data.assignments.0.id', (string) $active)
            ->assertJsonPath('data.assignments.0.driver_name', $session->driver->user->name)
            ->assertJsonPath('data.assignments.0.plate_number', $session->driver->defaultVehicle->plate_number)
            ->assertJsonPath('data.locations', [['id' => (string) $ast->id, 'name' => 'AST 2']]);
    }

    public function test_clock_out_uses_master_coordinates_and_is_saved_only_once(): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 4)->setTime(17, 10, 59, 123000));
        $security = User::factory()->security()->create();
        $session = WorkSession::factory()->create([
            'service_date' => '2026-12-04', 'recognized_start_at' => '2026-12-04 16:30:00', 'lock_version' => 2,
        ]);
        $assignment = $this->assign($session);
        $ast = Location::factory()->create(['name' => 'AST 2', 'latitude' => -6.91, 'longitude' => 110.41]);
        $payload = $this->requestBody($assignment, $ast);
        $this->actingAs($security);

        $receipt = $this->postJson(self::ENDPOINT, $payload)->assertCreated()
            ->assertJsonPath('data.clock_out_at', '2026-12-04T17:10:59.123000Z')
            ->assertJsonPath('data.location_name', 'AST 2')->assertJsonMissingPath('data.latitude')->json('data');
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.assignments', []);
        $this->travel(5)->minutes();
        $this->postJson(self::ENDPOINT, $payload)->assertOk()->assertExactJson(['data' => $receipt]);
        $this->postJson(self::ENDPOINT, array_replace($payload, ['location_id' => Location::factory()->create()->id]))->assertConflict();
        $this->postJson(self::ENDPOINT, $this->requestBody($assignment, $ast))->assertConflict();

        $this->assertDatabaseCount('attendance_events', 1);
        $this->assertDatabaseHas('attendance_events', [
            'work_session_id' => $session->id, 'return_assignment_id' => $assignment, 'recorded_by_user_id' => $security->id,
            'actor_role' => 'security', 'event_type' => 'clock_out', 'location_source' => 'master',
            'location_id' => $ast->id, 'location_name' => 'AST 2', 'location_type' => 'AST', 'latitude' => -6.91, 'longitude' => 110.41,
            'accuracy_meters' => null, 'distance_meters' => null, 'radius_meters_snapshot' => null, 'location_captured_at' => null,
            'recorded_at' => '2026-12-04 17:10:59.123000', 'received_at' => '2026-12-04 17:10:59.123000',
        ]);
        $this->assertDatabaseHas('work_sessions', [
            'id' => $session->id, 'service_date' => '2026-12-04', 'recognized_end_at' => '2026-12-04 17:10:59.123000',
            'recognized_duration_minutes' => 40, 'lock_version' => 3,
        ]);
    }

    public function test_clock_out_rejects_reassigned_sessions_mess_locations_and_other_roles(): void
    {
        $ast = Location::factory()->create();
        $mess = Location::factory()->mess()->create();
        $session = WorkSession::factory()->create();
        $active = $this->assign($session);
        $changed = WorkSession::factory()->create();
        $previous = $this->assign($changed);
        DB::table('return_assignments')->where('id', $previous)->update(['superseded_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
        $current = $this->assign($changed, Passenger::factory()->create());
        $payload = $this->requestBody($active, $ast);

        $this->getJson(self::ENDPOINT)->assertUnauthorized();
        $this->actingAs(User::factory()->it()->create())->postJson(self::ENDPOINT, $payload)->assertForbidden();
        $this->flushSession();
        $this->actingAs(User::factory()->security()->create());
        $this->postJson(self::ENDPOINT, $payload + ['latitude' => 0])->assertUnprocessable()->assertJsonValidationErrors('latitude');
        $this->postJson(self::ENDPOINT, $this->requestBody($active, $mess))->assertUnprocessable()->assertJsonValidationErrors('location_id');
        $this->postJson(self::ENDPOINT, $this->requestBody($previous, $ast))->assertConflict();
        $this->postJson(self::ENDPOINT, $this->requestBody($current, $ast))->assertConflict();
        $this->assertDatabaseCount('attendance_events', 0);
        $this->assertNull($session->refresh()->recognized_end_at);
    }
}
