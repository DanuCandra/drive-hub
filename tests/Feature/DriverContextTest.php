<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Passenger;
use App\Models\ServiceStandard;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkSession;
use App\Models\WorkSessionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DriverContextTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo(CarbonImmutable::parse('2026-11-22T17:05:06.123456Z'));
    }

    public function test_returns_the_authenticated_driver_defaults_and_real_options(): void
    {
        $actor = User::factory()->driver()->create(['name' => 'Budi Santoso', 'nik' => '00000123']);
        $passenger = Passenger::factory()->for(User::factory()->passenger()->state(['name' => 'Dian']))
            ->create([]);
        $vehicle = Vehicle::factory()->create(['name' => 'Avanza', 'plate_number' => 'H 1234 AST']);
        $driver = Driver::factory()->mess()->for($actor)->create([
            'default_return_destination_type' => 'AST',
            'default_passenger_id' => $passenger->id, 'default_vehicle_id' => $vehicle->id,
        ]);

        $this->actingAs($actor)->getJson('/api/v1/attendance/driver-context')->assertOk()
            ->assertExactJson(['data' => [
                'server_time' => '2026-11-22T17:05:06.123456Z', 'service_date' => '2026-11-23',
                'driver' => [
                    'id' => (string) $driver->id, 'name' => 'Budi Santoso', 'nik' => '00000123',
                    'default_origin_type' => 'MESS', 'default_return_destination_type' => 'AST',
                    'default_passenger_id' => (string) $passenger->id, 'default_vehicle_id' => (string) $vehicle->id,
                ],
                'current_session' => null,
                'passengers' => [['id' => (string) $passenger->id, 'name' => 'Dian', 'group' => 'AST', 'standard' => null, 'standard_ambiguous' => false]],
                'vehicles' => [['id' => (string) $vehicle->id, 'name' => 'Avanza', 'plate_number' => 'H 1234 AST']],
            ]]);
    }

    public function test_missing_defaults_remain_null_instead_of_selecting_the_first_option(): void
    {
        $driver = Driver::factory()->create([
            'default_origin_type' => null, 'default_return_destination_type' => null,
            'default_passenger_id' => null, 'default_vehicle_id' => null,
        ]);
        Passenger::factory()->create([]);
        Vehicle::factory()->create();

        $this->actingAs($driver->user)->getJson('/api/v1/attendance/driver-context')->assertOk()
            ->assertJsonPath('data.driver.default_origin_type', null)
            ->assertJsonPath('data.driver.default_return_destination_type', null)
            ->assertJsonPath('data.driver.default_passenger_id', null)
            ->assertJsonPath('data.driver.default_vehicle_id', null)
            ->assertJsonCount(1, 'data.passengers')->assertJsonCount(1, 'data.vehicles');
    }

    public function test_missing_master_data_returns_empty_options_without_inventing_records(): void
    {
        $driver = Driver::factory()->create(['default_vehicle_id' => null]);

        $this->actingAs($driver->user)->getJson('/api/v1/attendance/driver-context')->assertOk()
            ->assertJsonPath('data.current_session', null)
            ->assertJsonPath('data.passengers', [])->assertJsonPath('data.vehicles', []);
    }

    public function test_current_session_is_scoped_to_the_signed_in_driver_and_uses_the_existing_resource(): void
    {
        $otherSession = WorkSession::factory()->create(['service_date' => '2026-11-20']);
        $ownSession = WorkSession::factory()->create(['service_date' => '2026-11-22', 'lock_version' => 7]);
        $service = WorkSessionService::factory()->for($ownSession)->create();

        $this->actingAs($ownSession->driver->user)
            ->getJson('/api/v1/attendance/driver-context?driver_id='.$otherSession->driver_id)
            ->assertOk()->assertJsonPath('data.current_session.id', (string) $ownSession->id)
            ->assertJsonPath('data.current_session.driver.id', (string) $ownSession->driver_id)
            ->assertJsonPath('data.current_session.lock_version', 7)
            ->assertJsonPath('data.current_session.services.0.id', (string) $service->id)
            ->assertJsonPath('data.current_session.services.0.work_session_id', (string) $ownSession->id)
            ->assertJsonPath('data.current_session.return_available', false)
            ->assertJsonPath('data.current_session.missing_confirmations.departure', true);
    }

    public function test_oldest_open_session_takes_precedence_over_todays_session_and_sets_the_standard_date(): void
    {
        $driver = Driver::factory()->create();
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-23', 'status' => 'completed']);
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-22', 'status' => 'active']);
        $oldest = WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-21', 'status' => 'active']);
        $passenger = Passenger::factory()->create([]);
        $pastStandard = ServiceStandard::factory()->for($passenger)->create([
            'is_active' => false, 'pickup_time' => '05:30:00',
        ]);
        $currentStandard = ServiceStandard::factory()->for($passenger)->create([
            'version' => 2,
        ]);

        $this->actingAs($driver->user)->getJson('/api/v1/attendance/driver-context')->assertOk()
            ->assertJsonPath('data.service_date', '2026-11-23')
            ->assertJsonPath('data.current_session.id', (string) $oldest->id)
            ->assertJsonPath('data.current_session.service_date', '2026-11-21')
            ->assertJsonPath('data.passengers.0.standard.id', (string) $currentStandard->id)
            ->assertJsonPath('data.passengers.0.standard.pickup_at', '2026-11-20T23:00:00.000000Z')
            ->assertJsonPath('data.passengers.0.standard_ambiguous', false);
    }

    public function test_returns_todays_completed_session_when_no_session_is_open(): void
    {
        $driver = Driver::factory()->create();
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-22', 'status' => 'completed']);
        $today = WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-23', 'status' => 'completed']);

        $this->actingAs($driver->user)->getJson('/api/v1/attendance/driver-context')->assertOk()
            ->assertJsonPath('data.current_session.id', (string) $today->id)
            ->assertJsonPath('data.current_session.status', 'completed');
    }

    public function test_does_not_return_another_drivers_session_or_own_completed_history(): void
    {
        $driver = Driver::factory()->create();
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-22', 'status' => 'completed']);
        WorkSession::factory()->create(['service_date' => '2026-11-23']);

        $this->actingAs($driver->user)->getJson('/api/v1/attendance/driver-context')->assertOk()
            ->assertJsonPath('data.current_session', null);
    }

    public function test_options_include_both_valid_groups_with_active_user_accounts_and_active_vehicles_in_stable_order(): void
    {
        $driver = Driver::factory()->create(['default_vehicle_id' => null]);
        $mess = Passenger::factory()->mess()->for(User::factory()->passenger()->state(['name' => 'Zahra']))
            ->create([]);
        $ast = Passenger::factory()->for(User::factory()->passenger()->state(['name' => 'Adi']))
            ->create([]);
        Passenger::factory()->for(User::factory()->inactive()->passenger())->create();
        Passenger::factory()->for(User::factory()->ga())->create();
        Passenger::factory()->for(User::factory()->it())->create();
        Passenger::factory()->for(User::factory()->driver())->create();
        Passenger::factory()->create(['default_origin_type' => null]);
        Passenger::factory()->create(['default_origin_type' => 'LAIN']);
        $lastVehicle = Vehicle::factory()->create(['name' => 'Zenix', 'plate_number' => 'H 3000 AST']);
        $secondVehicle = Vehicle::factory()->create(['name' => 'Avanza', 'plate_number' => 'H 2000 AST']);
        $firstVehicle = Vehicle::factory()->create(['name' => 'Avanza', 'plate_number' => 'H 1000 AST']);
        Vehicle::factory()->inactive()->create();

        $this->actingAs($driver->user)->getJson('/api/v1/attendance/driver-context')->assertOk()
            ->assertJsonPath('data.passengers', [
                ['id' => (string) $ast->id, 'name' => 'Adi', 'group' => 'AST', 'standard' => null, 'standard_ambiguous' => false],
                ['id' => (string) $mess->id, 'name' => 'Zahra', 'group' => 'MESS', 'standard' => null, 'standard_ambiguous' => false],
            ])->assertJsonPath('data.vehicles', [
                ['id' => (string) $firstVehicle->id, 'name' => 'Avanza', 'plate_number' => 'H 1000 AST'],
                ['id' => (string) $secondVehicle->id, 'name' => 'Avanza', 'plate_number' => 'H 2000 AST'],
                ['id' => (string) $lastVehicle->id, 'name' => 'Zenix', 'plate_number' => 'H 3000 AST'],
            ]);
    }

    public function test_standards_use_each_passengers_group_active_period_and_preserve_null_and_zero(): void
    {
        $driver = Driver::factory()->mess()->create();
        $ast = Passenger::factory()->for(User::factory()->passenger()->state(['name' => 'Adi']))
            ->create([]);
        $mess = Passenger::factory()->mess()->for(User::factory()->passenger()->state(['name' => 'Beni']))
            ->create([]);
        $astStandard = ServiceStandard::factory()->for($ast)->create([
            'version' => 3, 'pickup_time' => '06:15:00',
            'outbound_minutes' => 0, 'return_minutes' => null,
        ]);
        ServiceStandard::factory()->for($ast)->create(['version' => 1, 'is_active' => false]);
        ServiceStandard::factory()->for($ast)->create(['version' => 4, 'is_active' => false]);
        ServiceStandard::factory()->for($ast)->create(['version' => 5, 'is_active' => false]);
        ServiceStandard::factory()->mess()->for($ast)->create();
        $messStandard = ServiceStandard::factory()->mess()->for($mess)->create(['pickup_time' => '05:45:00', 'return_minutes' => 0]);
        ServiceStandard::factory()->for($mess)->create([]);

        $this->actingAs($driver->user)->getJson('/api/v1/attendance/driver-context')->assertOk()
            ->assertJsonPath('data.passengers.0.standard', [
                'id' => (string) $astStandard->id, 'version' => 3, 'pickup_at' => '2026-11-22T23:15:00.000000Z',
                'outbound_minutes' => 0, 'return_minutes' => null,
            ])->assertJsonPath('data.passengers.0.standard_ambiguous', false)
            ->assertJsonPath('data.passengers.1.standard', [
                'id' => (string) $messStandard->id, 'version' => 1, 'pickup_at' => '2026-11-22T22:45:00.000000Z',
                'outbound_minutes' => null, 'return_minutes' => 0,
            ])->assertJsonPath('data.passengers.1.standard_ambiguous', false);
    }

    public function test_overlapping_effective_standards_are_flagged_without_guessing_the_latest_version(): void
    {
        $driver = Driver::factory()->create();
        $passenger = Passenger::factory()->create([]);
        ServiceStandard::factory()->for($passenger)->create([]);
        ServiceStandard::factory()->for($passenger)->create(['version' => 2]);

        $this->actingAs($driver->user)->getJson('/api/v1/attendance/driver-context')->assertOk()
            ->assertJsonPath('data.passengers.0.standard', null)
            ->assertJsonPath('data.passengers.0.standard_ambiguous', true);
    }

    public function test_unauthenticated_requests_return_401(): void
    {
        $this->getJson('/api/v1/attendance/driver-context')->assertUnauthorized();
    }

    #[DataProvider('nonDriverRoles')]
    public function test_non_driver_roles_return_403_even_if_they_have_a_driver_profile(string $role): void
    {
        $actor = User::factory()->create(['role' => $role]);
        Driver::factory()->for($actor)->create();

        $this->actingAs($actor)->getJson('/api/v1/attendance/driver-context')->assertForbidden();
    }

    /** @return array<string, array{string}> */
    public static function nonDriverRoles(): array
    {
        return ['User' => ['user'], 'GA' => ['ga'], 'IT' => ['it']];
    }

    public function test_inactive_driver_returns_401(): void
    {
        $actor = User::factory()->driver()->inactive()->create();
        Driver::factory()->for($actor)->create();

        $this->actingAs($actor)->getJson('/api/v1/attendance/driver-context')->assertUnauthorized();
    }

    public function test_driver_without_profile_returns_422_with_a_configuration_message(): void
    {
        $actor = User::factory()->driver()->create();

        $this->actingAs($actor)->getJson('/api/v1/attendance/driver-context')->assertUnprocessable()
            ->assertJsonPath('errors.driver.0', 'Profil Driver belum dikonfigurasi. Hubungi petugas untuk melengkapi data Driver.');
    }

    public function test_reading_context_does_not_mutate_operational_or_master_records(): void
    {
        $session = WorkSession::factory()->create(['lock_version' => 8]);
        $service = WorkSessionService::factory()->for($session)->create();
        $beforeSession = $session->fresh()->getRawOriginal();
        $beforeService = $service->fresh()->getRawOriginal();
        DB::enableQueryLog();

        $this->actingAs($session->driver->user)->getJson('/api/v1/attendance/driver-context')->assertOk();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertSame([], array_values(array_filter($queries, fn (array $query): bool => preg_match('/^\s*(insert|update|delete|merge|replace|alter|create|drop|truncate)\b/i', $query['query']) === 1)));
        $this->assertSame($beforeSession, $session->fresh()->getRawOriginal());
        $this->assertSame($beforeService, $service->fresh()->getRawOriginal());
        $this->assertDatabaseCount('work_sessions', 1);
        $this->assertDatabaseCount('work_session_services', 1);
        $this->assertDatabaseCount('service_confirmations', 0);
        $this->assertDatabaseCount('attendance_notes', 0);
        $this->assertDatabaseCount('attendance_revisions', 0);
        $this->assertDatabaseCount('attendance_reviews', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
