<?php

namespace Tests\Feature;

use App\Http\Resources\Api\V1\MasterRecordResource;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Passenger;
use App\Models\ServiceStandard;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkSession;
use App\Models\WorkSessionService;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    #[DataProvider('restrictedActors')]
    public function test_master_endpoints_refuse_non_admin_actors(?string $role, int $status): void
    {
        if ($role) {
            $this->actingAs(User::factory()->create(['role' => $role]));
        }
        foreach (['accounts', 'drivers', 'passengers', 'vehicles', 'standards'] as $entity) {
            $this->getJson('/api/v1/master/'.$entity)->assertStatus($status);
            $this->postJson('/api/v1/master/'.$entity, [])->assertStatus($status);
        }
    }

    public static function restrictedActors(): array
    {
        return [[null, 401], ['driver', 403], ['user', 403]];
    }

    public function test_account_creation_preserves_nik_creates_profile_and_audits_without_secrets(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $response = $this->postJson('/api/v1/master/accounts', [
            'nik' => '000007', 'name' => 'Driver Baru', 'role' => 'driver', 'password' => 'password8',
            'is_active' => true, 'email' => null,
        ])->assertCreated()->assertJsonPath('data.nik', '000007')->assertJsonMissingPath('data.password');
        $account = User::where('nik', '000007')->sole();
        $this->assertTrue(Hash::check('password8', $account->password));
        $this->assertFalse($account->must_change_password);
        $this->assertDatabaseHas('drivers', ['user_id' => $account->id, 'default_passenger_id' => null]);
        $audit = AuditLog::where('action', 'master.users.created')->sole();
        $this->assertArrayNotHasKey('password', $audit->after_values);
        $this->assertNull($audit->reason);
        $this->assertSame((string) $account->id, $response->json('data.id'));
    }

    public function test_ga_can_create_operational_users_but_cannot_grant_or_edit_admin_accounts(): void
    {
        $it = User::factory()->it()->create();
        $this->actingAs(User::factory()->ga()->create());
        $payload = ['nik' => '000009', 'name' => 'User Baru', 'role' => 'user', 'password' => 'password8', 'is_active' => true, 'reason' => 'Pendataan'];
        $this->postJson('/api/v1/master/accounts', $payload)->assertCreated();
        $this->assertDatabaseHas('passengers', ['user_id' => User::where('nik', '000009')->sole()->id]);
        foreach (['it', 'ga'] as $role) {
            $this->postJson('/api/v1/master/accounts', [...$payload, 'nik' => 'ADMIN-'.$role, 'role' => $role])
                ->assertUnprocessable()->assertJsonValidationErrors('role');
        }
        $this->getJson('/api/v1/master/accounts/'.$it->id)->assertNotFound();
        $this->getJson('/api/v1/master/accounts')->assertOk()->assertJsonCount(1, 'data');
        $this->assertDatabaseMissing('users', ['nik' => 'ADMIN-it']);
    }

    public function test_last_it_role_password_and_self_deactivation_are_protected(): void
    {
        $admin = User::factory()->it()->create();
        $this->actingAs($admin);
        $revision = $this->getJson('/api/v1/master/accounts/'.$admin->id)->assertOk()->json('data.revision');
        $data = ['nik' => $admin->nik, 'name' => $admin->name, 'role' => 'it', 'email' => $admin->email, 'is_active' => false, 'reason' => 'Ubah akun', 'revision' => $revision];
        $this->putJson('/api/v1/master/accounts/'.$admin->id, $data)->assertUnprocessable()->assertJsonValidationErrors('is_active');
        $this->putJson('/api/v1/master/accounts/'.$admin->id, [...$data, 'is_active' => true, 'role' => 'driver'])
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->putJson('/api/v1/master/accounts/'.$admin->id, [...$data, 'is_active' => true, 'password' => 'newpassword'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertTrue($admin->fresh()->is_active);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    #[DataProvider('roleTransitions')]
    public function test_it_can_change_account_roles_and_creates_the_needed_profile(string $from, string $to): void
    {
        $this->actingAs(User::factory()->it()->create());
        $target = User::factory()->create(['role' => $from])->fresh();
        $payload = ['nik' => $target->nik, 'name' => $target->name, 'email' => $target->email,
            'role' => $to, 'is_active' => true, 'revision' => MasterRecordResource::revision($target)];
        $this->putJson('/api/v1/master/accounts/'.$target->id, $payload)->assertOk()->assertJsonPath('data.role', $to);
        $this->assertSame($to, $target->fresh()->role);
        if ($to === 'driver') {
            $this->assertDatabaseHas('drivers', ['user_id' => $target->id]);
        } elseif ($to === 'user') {
            $this->assertDatabaseHas('passengers', ['user_id' => $target->id]);
        }
        $this->assertDatabaseHas('audit_logs', ['action' => 'master.users.updated', 'subject_id' => $target->id]);
        $this->putJson('/api/v1/master/accounts/'.$target->id, $payload)->assertConflict();
    }

    /** @return array<string, array{string, string}> */
    public static function roleTransitions(): array
    {
        $cases = [];
        foreach (User::ROLES as $from) {
            foreach (User::ROLES as $to) {
                if ($from !== $to) {
                    $cases[$from.' to '.$to] = [$from, $to];
                }
            }
        }

        return $cases;
    }

    public function test_ga_cannot_change_even_operational_account_roles(): void
    {
        $this->actingAs(User::factory()->ga()->create());
        $target = User::factory()->passenger()->create()->fresh();
        $this->putJson('/api/v1/master/accounts/'.$target->id, [
            'nik' => $target->nik, 'name' => $target->name, 'role' => 'driver', 'is_active' => true,
            'revision' => MasterRecordResource::revision($target),
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->assertSame('user', $target->fresh()->role);
    }

    #[DataProvider('operationalRoles')]
    public function test_operational_role_change_is_blocked_until_services_complete(string $role): void
    {
        $this->actingAs(User::factory()->it()->create());
        $service = WorkSessionService::factory()->create();
        $target = $role === 'driver' ? $service->workSession->driver->user : $service->passenger->user;
        $this->putJson('/api/v1/master/accounts/'.$target->id, [
            'nik' => $target->nik, 'name' => $target->name, 'role' => 'ga', 'is_active' => true,
            'revision' => MasterRecordResource::revision($target),
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->assertSame($role, $target->fresh()->role);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    /** @return array<string, array{string}> */
    public static function operationalRoles(): array
    {
        return ['Driver' => ['driver'], 'User' => ['user']];
    }

    public function test_role_change_releases_defaults_preserves_history_and_reuses_profile_on_return(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $driver = Driver::factory()->create();
        $passenger = Passenger::factory()->create(['default_driver_id' => $driver->id]);
        $service = WorkSessionService::factory()->create(['passenger_id' => $passenger->id,
            'work_session_id' => WorkSession::factory()->create(['driver_id' => $driver->id, 'status' => 'completed'])->id]);
        $target = $driver->user;
        $payload = ['nik' => $target->nik, 'name' => $target->name, 'role' => 'ga', 'is_active' => true,
            'revision' => MasterRecordResource::revision($target)];
        $this->putJson('/api/v1/master/accounts/'.$target->id, $payload)->assertOk();
        $this->assertNull($passenger->fresh()->default_driver_id);
        $this->assertNull($driver->fresh()->default_vehicle_id);
        $this->assertSame($driver->id, $service->fresh()->workSession->driver_id);
        $this->getJson('/api/v1/master/drivers/'.$driver->id)->assertNotFound();
        $this->putJson('/api/v1/master/accounts/'.$target->id, [...$payload, 'role' => 'driver',
            'revision' => MasterRecordResource::revision($target->fresh())])->assertOk();
        $this->assertSame($driver->id, $target->fresh()->driver->id);
        $this->getJson('/api/v1/master/drivers/'.$driver->id)->assertOk();
    }

    public function test_invalid_identity_password_and_unexpected_privileged_fields_are_rejected(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $this->postJson('/api/v1/master/accounts', [
            'nik' => '000010', 'name' => 'Test', 'role' => 'user', 'password' => '123', 'is_active' => true,
            'reason' => 'Baru', 'must_change_password' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors(['password', 'must_change_password']);
        $this->assertDatabaseCount('passengers', 0);
    }

    public function test_vehicle_update_uses_revision_and_deactivation_retains_driver_reference(): void
    {
        $this->actingAs(User::factory()->ga()->create());
        $response = $this->postJson('/api/v1/master/vehicles', ['plate_number' => 'H 123 AST', 'name' => 'Innova', 'vehicle_type' => 'MPV', 'is_active' => true])->assertCreated();
        $vehicle = Vehicle::findOrFail($response->json('data.id'));
        $driver = Driver::factory()->create(['default_vehicle_id' => $vehicle->id]);
        $values = ['plate_number' => $vehicle->plate_number, 'name' => 'Innova baru', 'vehicle_type' => 'MPV', 'is_active' => false, 'revision' => $response->json('data.revision')];
        $this->putJson('/api/v1/master/vehicles/'.$vehicle->id, $values)->assertOk()->assertJsonPath('data.is_active', false);
        $this->putJson('/api/v1/master/vehicles/'.$vehicle->id, [...$values, 'name' => 'Stale'])->assertConflict();
        $this->assertSame($vehicle->id, $driver->fresh()->default_vehicle_id);
        $this->assertSame('Innova baru', $vehicle->fresh()->name);
        $this->deleteJson('/api/v1/master/vehicles/'.$vehicle->id)->assertMethodNotAllowed();
    }

    public function test_driver_defaults_are_independent_from_passenger_default_driver(): void
    {
        $this->actingAs(User::factory()->ga()->create());
        $driver = Driver::factory()->create();
        $other = Driver::factory()->create();
        $passenger = Passenger::factory()->create(['default_driver_id' => $other->id]);
        $vehicle = Vehicle::factory()->create();
        $this->putJson('/api/v1/master/drivers/'.$driver->id, [
            'default_passenger_id' => $passenger->id, 'default_vehicle_id' => $vehicle->id,
            'default_origin_type' => 'AST', 'default_return_destination_type' => 'MESS',
            'reason' => 'Default layanan', 'revision' => MasterRecordResource::revision($driver),
        ])->assertOk()->assertJsonPath('data.default_passenger_id', (string) $passenger->id);
        $this->assertSame($other->id, $passenger->fresh()->default_driver_id);
        $this->assertSame($vehicle->id, $driver->fresh()->default_vehicle_id);
    }

    public function test_mess_defaults_require_matching_user_group_without_requiring_a_pickup_location(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $driver = Driver::factory()->create();
        $ast = Passenger::factory()->create();
        $values = ['default_passenger_id' => $ast->id, 'default_vehicle_id' => null, 'default_origin_type' => 'MESS', 'default_return_destination_type' => 'AST', 'reason' => 'MESS', 'revision' => MasterRecordResource::revision($driver)];
        $this->putJson('/api/v1/master/drivers/'.$driver->id, $values)->assertUnprocessable()->assertJsonValidationErrors('default_passenger_id');
        $mess = Passenger::factory()->mess()->create([]);
        $this->putJson('/api/v1/master/drivers/'.$driver->id, [...$values, 'default_passenger_id' => $mess->id])
            ->assertOk()->assertJsonPath('data.default_origin_type', 'MESS')->assertJsonPath('data.default_passenger_id', (string) $mess->id);
        $this->putJson('/api/v1/master/passengers/'.$mess->id, [
            'default_origin_type' => 'MESS', 'default_driver_id' => null,
            'reason' => 'Hapus lokasi', 'revision' => MasterRecordResource::revision($mess),
        ])->assertOk()->assertJsonMissingPath('data.pickup_location_id');
        $this->assertDatabaseHas('drivers', ['id' => $driver->id, 'default_origin_type' => 'MESS', 'default_passenger_id' => $mess->id]);
        $this->assertArrayNotHasKey('pickup_location_id', $mess->fresh()->getAttributes());
    }

    public function test_mess_driver_can_be_configured_before_selecting_a_default_user(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $driver = Driver::factory()->create();

        $this->putJson('/api/v1/master/drivers/'.$driver->id, [
            'default_origin_type' => 'MESS', 'default_return_destination_type' => 'MESS',
            'default_passenger_id' => null, 'default_vehicle_id' => null,
            'reason' => 'Konfigurasi awal kelompok Driver', 'revision' => MasterRecordResource::revision($driver),
        ])->assertOk()->assertJsonPath('data.default_origin_type', 'MESS')->assertJsonPath('data.default_passenger_id', null);

        $this->assertDatabaseHas('drivers', ['id' => $driver->id, 'default_origin_type' => 'MESS', 'default_passenger_id' => null, 'default_vehicle_id' => null]);
    }

    public function test_mess_list_filters_by_group_unless_a_specific_pickup_location_is_requested(): void
    {
        $this->actingAs(User::factory()->ga()->create());
        $a = Passenger::factory()->mess()->create();
        $b = Passenger::factory()->mess()->create();
        Passenger::factory()->create();

        $group = $this->getJson('/api/v1/master/passengers?origin_type=MESS')
            ->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame([(string) $b->id, (string) $a->id], array_column($group->json('data'), 'id'));

        $this->getJson('/api/v1/master/passengers?origin_type=AST')->assertOk()->assertJsonCount(1, 'data');
    }

    #[DataProvider('serviceGroups')]
    public function test_a_user_group_can_have_a_standard_without_fixed_location_references(string $origin): void
    {
        $this->actingAs(User::factory()->it()->create());
        $passenger = Passenger::factory()->create(['default_origin_type' => $origin]);

        $response = $this->postJson('/api/v1/master/standards', [
            'passenger_id' => $passenger->id, 'origin_type' => $origin,
            'pickup_time' => '06:00', 'outbound_minutes' => 30, 'return_minutes' => 45,
            'reason' => 'Standar kelompok layanan',
        ])->assertCreated()->assertJsonPath('data.origin_type', $origin)->assertJsonMissingPath('data.ast_location_id');

        $this->assertDatabaseHas('service_standards', [
            'id' => $response->json('data.id'), 'passenger_id' => $passenger->id,
            'origin_type' => $origin,
            'outbound_minutes' => $origin === 'MESS' ? 0 : 30, 'return_minutes' => $origin === 'MESS' ? 0 : 45,
        ]);
        $this->assertArrayNotHasKey('pickup_location_id', $passenger->fresh()->getAttributes());
    }

    /** @return array<string, array{string}> */
    public static function serviceGroups(): array
    {
        return ['AST' => ['AST'], 'MESS' => ['MESS']];
    }

    public function test_removed_pickup_location_is_rejected(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $passenger = Passenger::factory()->mess()->create();
        $this->putJson('/api/v1/master/passengers/'.$passenger->id, [
            'default_origin_type' => 'MESS', 'pickup_location_id' => 1,
            'revision' => MasterRecordResource::revision($passenger),
        ])->assertUnprocessable()->assertJsonValidationErrors('pickup_location_id');
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_removed_standard_location_and_validity_fields_are_rejected(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $passenger = Passenger::factory()->create();
        $this->postJson('/api/v1/master/standards', [
            'passenger_id' => $passenger->id, 'origin_type' => 'AST', 'ast_location_id' => 1,
            'pickup_time' => '06:00', 'effective_from' => '2026-01-01', 'effective_until' => '2026-12-31',
        ])->assertUnprocessable()->assertJsonValidationErrors(['ast_location_id', 'effective_from', 'effective_until']);
        $this->assertDatabaseCount('service_standards', 0);
    }

    public function test_group_configuration_needs_no_location_fields(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $passenger = Passenger::factory()->create();
        $this->putJson('/api/v1/master/passengers/'.$passenger->id, [
            'default_origin_type' => 'MESS', 'revision' => MasterRecordResource::revision($passenger),
        ])->assertOk()->assertJsonPath('data.default_origin_type', 'MESS')->assertJsonMissingPath('data.pickup_location_id');
    }

    public function test_standard_successor_retires_old_settings_and_preserves_snapshots(): void
    {
        $this->actingAs(User::factory()->ga()->create());
        $passenger = Passenger::factory()->create();
        $payload = ['passenger_id' => $passenger->id, 'origin_type' => 'AST',
            'pickup_time' => '06:00', 'outbound_minutes' => 30, 'return_minutes' => 45];
        $first = $this->postJson('/api/v1/master/standards', $payload)->assertCreated();
        $service = WorkSessionService::factory()->create(['passenger_id' => $passenger->id, 'service_standard_id' => $first->json('data.id')]);
        $this->putJson('/api/v1/master/standards/'.$first->json('data.id'), [...$payload,
            'pickup_time' => '06:15', 'outbound_minutes' => 40, 'revision' => $first->json('data.revision')])
            ->assertOk()->assertJsonPath('data.pickup_time', '06:15');
        $previous = ServiceStandard::findOrFail($first->json('data.id'));
        $this->assertFalse($previous->is_active);
        $this->assertSame(30, $previous->outbound_minutes);
        $this->assertSame(45, $previous->return_minutes);
        $this->assertDatabaseHas('audit_logs', ['action' => 'master.service_standards.replaced']);
        $this->assertSame((int) $first->json('data.id'), $service->fresh()->service_standard_id);
        $this->assertSame(30, $service->fresh()->standard_outbound_minutes);
    }

    public function test_standards_can_be_saved_and_edited_repeatedly_without_locations_or_validity_dates(): void
    {
        $this->travelTo(now('Asia/Jakarta')->setDate(2026, 11, 24));
        $this->actingAs(User::factory()->ga()->create());
        $passenger = Passenger::factory()->create([]);
        $payload = ['passenger_id' => $passenger->id, 'origin_type' => 'AST',
            'pickup_time' => '06:00', 'outbound_minutes' => 30, 'return_minutes' => 45];
        $first = $this->postJson('/api/v1/master/standards', $payload)->assertCreated()
            ->assertJsonMissingPath('data.effective_from')->assertJsonMissingPath('data.ast_location_id');
        $snapshot = WorkSessionService::factory()->create(['passenger_id' => $passenger->id,
            'service_standard_id' => $first->json('data.id'), 'standard_outbound_minutes' => 30]);
        $url = '/api/v1/master/standards/'.$first->json('data.id');
        $second = $this->putJson($url, [...$payload, 'outbound_minutes' => 40, 'revision' => $first->json('data.revision')])
            ->assertOk()->assertJsonPath('data.pickup_time', '06:00')->assertJsonPath('data.outbound_minutes', 40);
        $this->assertNotSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseHas('service_standards', ['id' => $first->json('data.id'), 'is_active' => false,
            'outbound_minutes' => 30]);
        $this->assertSame(30, $snapshot->fresh()->standard_outbound_minutes);
        $this->putJson($url, [...$payload, 'revision' => $first->json('data.revision')])->assertConflict();
        $third = $this->putJson('/api/v1/master/standards/'.$second->json('data.id'), [
            ...$payload, 'pickup_time' => '06:10', 'revision' => $second->json('data.revision'),
        ])->assertOk()->assertJsonPath('data.pickup_time', '06:10');
        $this->getJson('/api/v1/master/standards')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $third->json('data.id'));
        $this->postJson('/api/v1/master/standards', $payload)->assertUnprocessable()->assertJsonValidationErrors('passenger_id');
        $this->assertDatabaseCount('service_standards', 3);
    }

    public function test_standard_edit_closes_an_older_period_and_keeps_past_snapshot_values(): void
    {
        $this->travelTo(now('Asia/Jakarta')->setDate(2026, 11, 24));
        $this->actingAs(User::factory()->it()->create());
        $old = ServiceStandard::factory()->create();
        $service = WorkSessionService::factory()->create(['service_standard_id' => $old->id]);
        $payload = ['passenger_id' => $old->passenger_id, 'origin_type' => $old->origin_type,
            'pickup_time' => '06:15', 'outbound_minutes' => 40, 'return_minutes' => 50,
            'revision' => MasterRecordResource::revision($old)];
        $this->putJson('/api/v1/master/standards/'.$old->id, $payload)->assertOk()->assertJsonPath('data.outbound_minutes', 40);
        $this->assertSame(30, $old->fresh()->outbound_minutes);
        $this->assertSame(30, $service->fresh()->standard_outbound_minutes);
        $this->getJson('/api/v1/master/standards')->assertJsonCount(1, 'data');
    }

    public function test_mess_standard_uses_direct_confirmation_times_without_travel_offsets(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $passenger = Passenger::factory()->mess()->create([]);
        $payload = ['passenger_id' => $passenger->id, 'origin_type' => 'MESS', 'pickup_time' => '06:00'];
        $first = $this->postJson('/api/v1/master/standards', $payload)->assertCreated()
            ->assertJsonPath('data.outbound_minutes', 0)->assertJsonPath('data.return_minutes', 0);
        $this->putJson('/api/v1/master/standards/'.$first->json('data.id'), [...$payload,
            'outbound_minutes' => 30, 'return_minutes' => 45, 'revision' => $first->json('data.revision'),
        ])->assertOk()->assertJsonPath('data.outbound_minutes', 0)->assertJsonPath('data.return_minutes', 0);
    }

    public function test_unconfigured_durations_remain_null_and_user_group_must_match(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $passenger = Passenger::factory()->create();
        $data = ['passenger_id' => $passenger->id, 'origin_type' => 'AST',
            'pickup_time' => '06:00', 'outbound_minutes' => null, 'return_minutes' => null];
        $this->postJson('/api/v1/master/standards', $data)->assertCreated()->assertJsonPath('data.outbound_minutes', null)->assertJsonPath('data.return_minutes', null);
        $this->postJson('/api/v1/master/standards', [...$data, 'origin_type' => 'MESS'])->assertUnprocessable()->assertJsonValidationErrors('origin_type');
    }

    public function test_location_master_endpoints_are_removed(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/master/locations')->assertNotFound();
        $this->postJson('/api/v1/master/locations', ['name' => 'AST'])->assertNotFound();
        $this->putJson('/api/v1/master/locations/1', ['name' => 'AST'])->assertNotFound();
        $this->assertFalse(Schema::hasTable('locations'));
    }

    public function test_failed_audit_rolls_back_account_and_profile_creation(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $event = 'eloquent.creating: '.AuditLog::class;
        Event::listen($event, function (): void {
            throw new \RuntimeException('Audit unavailable');
        });
        try {
            $this->postJson('/api/v1/master/accounts', ['nik' => 'ROLLBACK', 'name' => 'Rollback', 'role' => 'driver', 'password' => 'password8', 'is_active' => true, 'reason' => 'Atomic'])->assertStatus(500);
            $this->assertDatabaseMissing('users', ['nik' => 'ROLLBACK']);
            $this->assertDatabaseCount('drivers', 0);
        } finally {
            Event::forget($event);
        }
    }

    public function test_master_writes_require_csrf_even_with_an_authenticated_account(): void
    {
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->actingAs(User::factory()->ga()->create());
        $values = ['plate_number' => 'H 100 AST', 'name' => 'Kendaraan', 'is_active' => true, 'reason' => 'Pendataan'];
        $this->postJson('/api/v1/master/vehicles', $values)->assertStatus(419);
        $this->assertDatabaseCount('vehicles', 0);
        $this->withSession(['_token' => 'master-token'])->withHeader('X-CSRF-TOKEN', 'master-token')->postJson('/api/v1/master/vehicles', $values)->assertCreated();
    }
}
