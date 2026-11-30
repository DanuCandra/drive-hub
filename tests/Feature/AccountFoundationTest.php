<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\ServiceStandard;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\DevelopmentSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Auth;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountFoundationTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    #[DataProvider('seededAccounts')]
    public function test_each_seeded_role_can_sign_in_read_its_profile_and_sign_out(string $nik, string $role, string $accountPath): void
    {
        $this->seed(DevelopmentSeeder::class);

        $this->postJson('/api/v1/auth/login', ['nik' => $nik, 'password' => '123'])
            ->assertOk()->assertJsonPath('data.role', $role)->assertJsonPath('data.must_change_password', false);
        $this->get($accountPath)->assertOk();
        $profile = $this->getJson('/api/v1/auth/profile')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.role', $role)->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.email');
        if ($role === 'driver') {
            $profile->assertJsonPath('data.driver.default_vehicle.plate_number', 'H 1699 PQ')
                ->assertJsonPath('data.driver.default_vehicle.brand', 'Toyota')
                ->assertJsonCount(3, 'data.driver.default_passengers')->assertJsonPath('data.passenger', null);
        } elseif ($role === 'user') {
            $profile->assertJsonPath('data.passenger.default_driver.nik', 'DRV001')
                ->assertJsonPath('data.passenger.origin_type', 'AST')->assertJsonPath('data.driver', null);
        } else {
            $profile->assertExactJson(['data' => ['role' => $role, 'driver' => null, 'passenger' => null]]);
        }
        $this->postJson('/api/v1/auth/logout')->assertNoContent();
        Auth::forgetGuards();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
        $this->getJson('/api/v1/auth/profile')->assertUnauthorized();
    }

    /** @return array<string, array{string, string, string}> */
    public static function seededAccounts(): array
    {
        return [
            'IT' => ['IT001', 'it', '/admin/it/account'],
            'GA' => ['GA001', 'ga', '/admin/ga/account'],
            'Driver' => ['DRV001', 'driver', '/driver/account'],
            'User' => ['USR001', 'user', '/user/account'],
        ];
    }

    public function test_profile_is_self_scoped_and_cannot_be_changed_with_request_parameters(): void
    {
        $driver = Driver::factory()->create();
        $assigned = Passenger::factory()->for($driver, 'defaultDriver')->create();
        $otherDriver = Driver::factory()->create();
        Passenger::factory()->for($otherDriver, 'defaultDriver')->create();

        $this->actingAs($driver->user)->getJson('/api/v1/auth/profile?user_id='.$otherDriver->user_id.'&driver_id='.$otherDriver->id.'&role=it')
            ->assertOk()->assertJsonPath('data.role', 'driver')->assertJsonPath('data.driver.id', (string) $driver->id)
            ->assertJsonCount(1, 'data.driver.default_passengers')
            ->assertJsonPath('data.driver.default_passengers.0.nik', $assigned->user->nik)
            ->assertJsonMissingPath('data.driver.default_passengers.0.password')
            ->assertDontSee($otherDriver->user->nik);
        $this->putJson('/api/v1/auth/profile', ['default_vehicle_id' => $otherDriver->default_vehicle_id])
            ->assertMethodNotAllowed();
        $this->assertSame('driver', $driver->user->fresh()->role);
        $this->assertSame($driver->default_vehicle_id, $driver->fresh()->default_vehicle_id);
    }

    public function test_a_profile_not_yet_configured_has_an_explicit_empty_result(): void
    {
        $driverAccount = User::factory()->driver()->create();

        $this->actingAs($driverAccount)->getJson('/api/v1/auth/profile')->assertOk()
            ->assertExactJson(['data' => ['role' => 'driver', 'driver' => null, 'passenger' => null]]);
        $driver = Driver::factory()->for($driverAccount, 'user')->create(['default_vehicle_id' => null]);
        $this->getJson('/api/v1/auth/profile')->assertOk()
            ->assertJsonPath('data.driver.id', (string) $driver->id)
            ->assertJsonPath('data.driver.default_vehicle', null)->assertJsonCount(0, 'data.driver.default_passengers');
    }

    public function test_mess_user_profile_and_default_vehicle_follow_the_current_relationships(): void
    {
        $driver = Driver::factory()->create();
        $passenger = Passenger::factory()->mess()->for($driver, 'defaultDriver')->create();
        $replacement = Vehicle::factory()->create(['brand' => 'Suzuki', 'model' => 'Ertiga', 'plate_number' => 'H 1001 AST']);

        $driver->update(['default_vehicle_id' => $replacement->id]);

        $this->actingAs($passenger->user)->getJson('/api/v1/auth/profile')->assertOk()
            ->assertJsonPath('data.passenger.origin_type', 'MESS')
            ->assertJsonPath('data.passenger.mess.id', (string) $passenger->mess_location_id)
            ->assertJsonPath('data.passenger.pickup_time', '06:00')
            ->assertJsonPath('data.passenger.default_driver.nik', $driver->user->nik)
            ->assertJsonPath('data.passenger.default_driver.default_vehicle.plate_number', 'H 1001 AST');
    }

    public function test_changing_a_passengers_driver_changes_the_reverse_relation_without_another_default_field(): void
    {
        $first = Driver::factory()->create();
        $second = Driver::factory()->create();
        $passenger = Passenger::factory()->for($first, 'defaultDriver')->create();

        $passenger->update(['default_driver_id' => $second->id]);

        $this->assertCount(0, $first->fresh()->defaultForPassengers);
        $this->assertSame($passenger->id, $second->fresh()->defaultForPassengers->sole()->id);
        $this->assertTrue($passenger->fresh()->defaultDriver->is($second));
    }

    public function test_location_and_return_standard_relations_match_the_new_schema(): void
    {
        $location = Location::factory()->mess()->create();
        $passenger = Passenger::factory()->mess()->for($location, 'messLocation')->create();
        $standard = ServiceStandard::factory()->for($passenger, 'passenger')->create(['outbound_minutes' => 25, 'return_minutes' => 45]);

        $this->assertTrue($passenger->fresh()->messLocation->is($location));
        $this->assertSame($passenger->id, $location->fresh()->passengers->sole()->id);
        $this->assertTrue($standard->fresh()->passenger->is($passenger));
        $this->assertSame(25, $passenger->fresh()->serviceStandard->outbound_minutes);
        $this->assertSame(45, $passenger->fresh()->serviceStandard->return_minutes);
        $this->assertSame('06:00:00', $location->clock_in_time);
        $this->assertSame('MESS', $location->type);
    }

    public function test_guest_and_disabled_accounts_cannot_read_profiles(): void
    {
        $this->getJson('/api/v1/auth/profile')->assertUnauthorized();
        $account = User::factory()->driver()->inactive()->create();

        $this->actingAs($account)->getJson('/api/v1/auth/profile')->assertUnauthorized();

        $this->assertGuest();
    }

    public function test_role_changes_revoke_the_previous_session(): void
    {
        $account = User::factory()->driver()->create();
        $this->postJson('/api/v1/auth/login', ['nik' => $account->nik, 'password' => 'password'])->assertOk();
        $account->forceFill(['role' => 'ga'])->save();
        Auth::forgetGuards();

        $this->getJson('/api/v1/auth/profile')->assertUnauthorized();

        $this->assertGuest();
        $this->postJson('/api/v1/auth/login', ['nik' => $account->nik, 'password' => 'password'])
            ->assertOk()->assertJsonPath('data.role', 'ga');
    }

    public function test_server_trims_nik_without_losing_its_leading_zeros(): void
    {
        User::factory()->driver()->create(['nik' => '00001234']);

        $this->postJson('/api/v1/auth/login', ['nik' => ' 00001234 ', 'password' => 'password'])
            ->assertOk()->assertJsonPath('data.nik', '00001234');

        $this->assertAuthenticated();
    }
}
