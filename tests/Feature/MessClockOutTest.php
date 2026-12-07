<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use App\Models\WorkSession;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class MessClockOutTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const string ENDPOINT = '/api/v1/portal/mess-clock-out';

    private function assign(WorkSession $session, ?Passenger $passenger): int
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

    private function requestBody(int $assignmentId): array
    {
        return [
            'assignment_id' => (string) $assignmentId, 'latitude' => -6.9, 'longitude' => 110.4,
            'accuracy_meters' => 8.25, 'captured_at' => now('UTC')->subSecond()->format('Y-m-d\TH:i:s.v\Z'),
            'idempotency_key' => Str::uuid()->toString(),
        ];
    }

    #[TestWith(['AST'])]
    #[TestWith(['MESS'])]
    public function test_selected_user_can_close_at_either_registered_type_after_midnight_with_gps_and_exact_retry(string $type): void
    {
        $this->travelTo(now('UTC')->setDate(2026, 12, 3)->setTime(17, 5, 59, 123000));
        $passenger = Passenger::factory()->create();
        $location = Location::factory()->create(['type' => $type, 'name' => $type.' Kedua', 'radius_meters' => 100]);
        $session = WorkSession::factory()->create([
            'service_date' => '2026-12-03', 'recognized_start_at' => '2026-12-03 16:30:00', 'lock_version' => 2,
        ]);
        $assignment = $this->assign($session, $passenger);
        $payload = $this->requestBody($assignment);
        $this->actingAs($passenger->user);

        $receipt = $this->postJson(self::ENDPOINT, $payload)->assertCreated()
            ->assertJsonPath('data.assignment_id', (string) $assignment)->assertJsonPath('data.clock_out_at', '2026-12-03T17:05:59.123000Z')
            ->assertJsonPath('data.location_name', $location->name)->assertJsonMissingPath('data.latitude')->json('data');
        $this->getJson(self::ENDPOINT)->assertOk()->assertJsonPath('data.assignments', []);
        $this->travel(3)->minutes();
        $this->postJson(self::ENDPOINT, $payload)->assertOk()->assertExactJson(['data' => $receipt]);
        $this->postJson(self::ENDPOINT, array_replace($payload, ['latitude' => -6.9001]))->assertConflict();
        $this->postJson(self::ENDPOINT, $this->requestBody($assignment))->assertConflict();

        $this->assertDatabaseCount('attendance_events', 1);
        $this->assertDatabaseHas('attendance_events', [
            'work_session_id' => $session->id, 'return_assignment_id' => $assignment, 'recorded_by_user_id' => $passenger->user_id,
            'actor_role' => 'user', 'event_type' => 'clock_out', 'location_source' => 'gps',
            'location_id' => $location->id, 'location_name' => $location->name, 'location_type' => $type,
            'latitude' => -6.9, 'longitude' => 110.4, 'accuracy_meters' => 8.25, 'distance_meters' => 0,
            'radius_meters_snapshot' => 100, 'location_captured_at' => '2026-12-03 17:05:58.123000',
            'recorded_at' => '2026-12-03 17:05:59.123000', 'idempotency_key' => $payload['idempotency_key'],
        ]);
        $this->assertDatabaseHas('work_sessions', [
            'id' => $session->id, 'service_date' => '2026-12-03', 'recognized_end_at' => '2026-12-03 17:05:59.123000',
            'recognized_duration_minutes' => 35, 'lock_version' => 3,
        ]);
        $this->flushSession();
        $this->actingAs(User::factory()->it()->create())->getJson('/api/v1/admin/attendance/'.$session->id)
            ->assertOk()->assertJsonPath('data.locations.clock_out', $location->name);
    }

    public function test_home_lists_only_the_users_current_open_mess_assignments_and_rejects_stale_ones(): void
    {
        $passenger = Passenger::factory()->create();
        $other = Passenger::factory()->create();
        $session = WorkSession::factory()->create();
        $reassigned = $this->assign($session, $passenger);
        DB::table('return_assignments')->where('id', $reassigned)->update(['superseded_at' => now('UTC')->format('Y-m-d H:i:s.u')]);
        $otherAssignment = $this->assign($session, $other);
        $astAssignment = $this->assign(WorkSession::factory()->create(), null);
        $closed = WorkSession::factory()->create([
            'recognized_start_at' => now('UTC')->subHours(2), 'recognized_end_at' => now('UTC')->subHour(), 'recognized_duration_minutes' => 60,
        ]);
        $this->assign($closed, $passenger);
        $open = WorkSession::factory()->create();
        $active = $this->assign($open, $passenger);
        $alsoActive = $this->assign(WorkSession::factory()->create(), $passenger);

        $this->getJson(self::ENDPOINT)->assertUnauthorized();
        $this->actingAs(Driver::factory()->create()->user)->postJson(self::ENDPOINT, $this->requestBody($active))->assertForbidden();
        $this->flushSession();
        $this->actingAs($passenger->user)->getJson(self::ENDPOINT)->assertOk()->assertJsonCount(2, 'data.assignments')
            ->assertJsonPath('data.assignments.0.id', (string) $active)->assertJsonPath('data.assignments.1.id', (string) $alsoActive)
            ->assertJsonPath('data.assignments.0.driver_name', $open->driver->user->name)
            ->assertJsonPath('data.assignments.0.vehicle_brand', $open->driver->defaultVehicle->brand)
            ->assertJsonPath('data.assignments.0.vehicle_model', $open->driver->defaultVehicle->model)
            ->assertJsonPath('data.assignments.0.plate_number', $open->driver->defaultVehicle->plate_number);
        foreach ([$reassigned, $otherAssignment, $astAssignment] as $ineligible) {
            $this->postJson(self::ENDPOINT, $this->requestBody($ineligible))->assertConflict();
        }
        $this->assertDatabaseCount('attendance_events', 0);
    }

    public function test_outside_locations_and_unreliable_gps_do_not_close_the_session(): void
    {
        $this->freezeSecond();
        $passenger = Passenger::factory()->create();
        Location::factory()->create(['latitude' => -6.93]);
        $nearest = Location::factory()->mess()->create(['latitude' => -6.91]);
        $session = WorkSession::factory()->create();
        $this->actingAs($passenger->user);
        $payload = $this->requestBody($this->assign($session, $passenger));

        $this->postJson(self::ENDPOINT, $payload)->assertUnprocessable()
            ->assertJsonPath('errors.location.0', 'Di luar radius lokasi absensi.')
            ->assertJsonPath('data.nearest_location_name', $nearest->name)
            ->assertJsonPath('data.location_name', null);
        $this->postJson(self::ENDPOINT, array_replace($payload, ['latitude' => -6.91, 'accuracy_meters' => 120]))
            ->assertUnprocessable()->assertJsonPath('errors.location.0', 'Lokasi belum akurat. Coba lagi di tempat terbuka.');
        $this->postJson(self::ENDPOINT, array_replace($payload, ['latitude' => -6.91, 'captured_at' => now('UTC')->subMinutes(3)->format('Y-m-d\TH:i:s.v\Z')]))
            ->assertUnprocessable()->assertJsonValidationErrors('captured_at');
        $this->assertDatabaseCount('attendance_events', 0);
        $this->assertNull($session->refresh()->recognized_end_at);
    }

    public function test_duplicate_pins_do_not_close_a_session(): void
    {
        $passenger = Passenger::factory()->create();
        $session = WorkSession::factory()->create();
        Location::factory()->create();
        Location::factory()->mess()->create();
        $payload = $this->requestBody($this->assign($session, $passenger));

        $this->actingAs($passenger->user)->postJson(self::ENDPOINT, $payload)->assertUnprocessable()
            ->assertJsonPath('data.status', 'ambiguous')->assertJsonPath('data.location_name', null);
        $this->assertNull($session->refresh()->recognized_end_at);
    }

    public function test_location_preview_is_scoped_to_open_assignments_and_does_not_record_attendance(): void
    {
        $this->freezeSecond();
        $passenger = Passenger::factory()->create();
        $session = WorkSession::factory()->create();
        $assignment = $this->assign($session, $passenger);
        $fix = array_diff_key($this->requestBody($assignment), array_flip(['assignment_id', 'idempotency_key']));
        $endpoint = self::ENDPOINT.'/location-check';

        $this->postJson($endpoint, $fix)->assertUnauthorized();
        $this->actingAs($session->driver->user)->postJson($endpoint, $fix)->assertForbidden();
        $this->flushSession();
        $this->actingAs(Passenger::factory()->create()->user)->postJson($endpoint, $fix)->assertConflict();
        $this->flushSession();
        $this->actingAs($passenger->user)->postJson($endpoint, $fix)->assertOk()->assertJsonPath('data.status', 'unconfigured');

        Location::factory()->mess()->create(['latitude' => -6.93]);
        $nearest = Location::factory()->create(['latitude' => -6.91, 'radius_meters' => 100]);
        $this->postJson($endpoint, $fix)->assertOk()->assertExactJson(['data' => [
            'status' => 'outside', 'location_name' => null, 'nearest_location_name' => $nearest->name, 'valid_for_seconds' => 119,
        ]]);
        $this->postJson($endpoint, array_replace($fix, ['latitude' => -6.91]))->assertOk()->assertExactJson(['data' => [
            'status' => 'inside', 'location_name' => $nearest->name, 'nearest_location_name' => null, 'valid_for_seconds' => 119,
        ]]);
        $this->postJson($endpoint, array_replace($fix, ['latitude' => -6.91, 'accuracy_meters' => 120]))
            ->assertOk()->assertJsonPath('data.status', 'uncertain')->assertJsonPath('data.nearest_location_name', null);
        $this->postJson($endpoint, array_replace($fix, ['captured_at' => now('UTC')->subMinutes(3)->format('Y-m-d\TH:i:s.v\Z')]))
            ->assertUnprocessable()->assertJsonValidationErrors('captured_at');

        $this->assertDatabaseCount('attendance_events', 0);
        $this->assertNull($session->refresh()->recognized_end_at);
    }
}
