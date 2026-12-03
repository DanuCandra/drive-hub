<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

class LocationCheckTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-11-28 00:00:00 UTC');
    }

    /** @return array<string, mixed> */
    private function fix(float $latitude = 0, float $accuracy = 5): array
    {
        return ['latitude' => $latitude, 'longitude' => 0, 'accuracy_meters' => $accuracy, 'captured_at' => now('UTC')->format('Y-m-d\TH:i:s.v\Z')];
    }

    public function test_only_active_drivers_with_profiles_can_check_locations(): void
    {
        $this->postJson('/api/v1/portal/location-check', $this->fix())->assertUnauthorized();
        foreach (['user', 'ga', 'it'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->postJson('/api/v1/portal/location-check', $this->fix())->assertForbidden();
        }
        $this->flushSession();
        $this->actingAs(User::factory()->driver()->create());
        $this->postJson('/api/v1/portal/location-check', $this->fix())->assertUnprocessable();
        $this->flushSession();
        $this->actingAs(User::factory()->driver()->create(['is_active' => false]));
        $this->postJson('/api/v1/portal/location-check', $this->fix())->assertUnauthorized();
    }

    public function test_all_official_ast_and_mess_locations_are_available_without_driver_binding(): void
    {
        $this->actingAs(Driver::factory()->create()->user);
        $ast = Location::factory()->create(['latitude' => 0, 'longitude' => 0, 'radius_meters' => 150]);
        $mess = Location::factory()->mess()->create(['latitude' => 1, 'longitude' => 0, 'radius_meters' => 150]);
        $this->postJson('/api/v1/portal/location-check', $this->fix())->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.status', 'inside')->assertJsonPath('data.location.id', (string) $ast->id)
            ->assertJsonPath('data.attendance_recorded', false)->assertJsonPath('data.accuracy_meters', 5);
        $this->postJson('/api/v1/portal/location-check', $this->fix(1))->assertOk()->assertJsonPath('data.status', 'inside')->assertJsonPath('data.location.id', (string) $mess->id);
        $this->assertDatabaseCount('work_sessions', 0);
        $this->assertDatabaseCount('attendance_events', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_outside_and_uncertain_fixes_are_distinct_and_do_not_approve_attendance(): void
    {
        $this->actingAs(Driver::factory()->create()->user);
        Location::factory()->create(['latitude' => 0, 'longitude' => 0, 'radius_meters' => 150]);
        $this->postJson('/api/v1/portal/location-check', $this->fix(0.003))->assertOk()->assertJsonPath('data.status', 'outside')->assertJsonPath('data.location.inside_radius', false);
        $this->postJson('/api/v1/portal/location-check', $this->fix(0.001, 50))->assertOk()->assertJsonPath('data.status', 'uncertain')->assertJsonPath('data.location.inside_radius', true);
        $this->postJson('/api/v1/portal/location-check', $this->fix(0, 1000))->assertOk()->assertJsonPath('data.status', 'uncertain')->assertJsonPath('data.attendance_recorded', false);
        $this->assertDatabaseCount('attendance_events', 0);
    }

    public function test_clock_in_availability_uses_each_visible_locations_window(): void
    {
        $this->travelTo('2026-11-28 05:25:00 Asia/Jakarta');
        $this->actingAs(Driver::factory()->create()->user);
        Location::factory()->create(['latitude' => 0, 'longitude' => 0, 'clock_in_window_minutes' => 5]);
        Location::factory()->mess()->create(['latitude' => 1, 'longitude' => 0, 'clock_in_window_minutes' => 20]);

        $this->postJson('/api/v1/portal/location-check', $this->fix())->assertOk()
            ->assertJsonPath('data.clock_in_opens_at', '2026-11-27T22:25:00.000000Z')
            ->assertJsonPath('data.clock_in_available', true)
            ->assertJsonPath('data.early_clock_in_available', false);
        $this->postJson('/api/v1/portal/location-check', $this->fix(1))->assertOk()
            ->assertJsonPath('data.clock_in_opens_at', '2026-11-27T22:40:00.000000Z')
            ->assertJsonPath('data.clock_in_available', false)
            ->assertJsonPath('data.early_clock_in_available', true);
        $this->postJson('/api/v1/portal/location-check', $this->fix(2))->assertOk()
            ->assertJsonPath('data.clock_in_opens_at', null)
            ->assertJsonPath('data.clock_in_available', false)
            ->assertJsonPath('data.early_clock_in_available', false);
    }

    public function test_a_containing_official_circle_wins_over_a_closer_non_containing_circle(): void
    {
        $this->actingAs(Driver::factory()->create()->user);
        Location::factory()->create(['latitude' => 0.0001, 'longitude' => 0, 'radius_meters' => 5]);
        $inside = Location::factory()->create(['latitude' => 0.001, 'longitude' => 0, 'radius_meters' => 200]);
        $this->postJson('/api/v1/portal/location-check', $this->fix())->assertOk()->assertJsonPath('data.status', 'inside')->assertJsonPath('data.location.id', (string) $inside->id);
    }

    public function test_missing_configuration_is_an_empty_state(): void
    {
        $this->actingAs(Driver::factory()->create()->user);
        $this->postJson('/api/v1/portal/location-check', $this->fix())->assertOk()->assertJsonPath('data.status', 'unconfigured')->assertJsonPath('data.location', null);
    }

    public function test_an_uncertain_official_circle_wins_over_a_closer_definitely_outside_circle(): void
    {
        $this->actingAs(Driver::factory()->create()->user);
        Location::factory()->create(['latitude' => 0.00054, 'longitude' => 0, 'radius_meters' => 5]);
        $possible = Location::factory()->create(['latitude' => 0.001, 'longitude' => 0, 'radius_meters' => 100]);
        $this->postJson('/api/v1/portal/location-check', $this->fix(0, 50))->assertOk()
            ->assertJsonPath('data.status', 'uncertain')->assertJsonPath('data.location.id', (string) $possible->id);
    }

    public function test_invalid_coordinates_and_client_chosen_location_or_approval_are_rejected(): void
    {
        $this->actingAs(Driver::factory()->create()->user);
        foreach ([['latitude' => 91], ['longitude' => -181], ['accuracy_meters' => -1], ['accuracy_meters' => '1e999'], ['latitude' => 'NaN'], ['captured_at' => 'today'], ['location_id' => 1], ['inside_radius' => true]] as $invalid) {
            $this->postJson('/api/v1/portal/location-check', array_replace($this->fix(), $invalid))->assertUnprocessable()->assertJsonValidationErrors(array_key_first($invalid));
        }
    }

    public function test_stale_future_and_almost_expired_fixes_do_not_gain_a_fresh_full_validity_window(): void
    {
        $this->actingAs(Driver::factory()->create()->user);
        foreach ([-61, 11] as $offset) {
            $fix = $this->fix();
            $fix['captured_at'] = now('UTC')->addSeconds($offset)->format('Y-m-d\TH:i:s.v\Z');
            $this->postJson('/api/v1/portal/location-check', $fix)->assertUnprocessable()->assertJsonValidationErrors('captured_at');
        }
        $fix['captured_at'] = now('UTC')->subSeconds(55)->format('Y-m-d\TH:i:s.v\Z');
        $this->postJson('/api/v1/portal/location-check', $fix)->assertOk()->assertJsonPath('data.valid_for_seconds', 5);
    }

    public function test_https_helper_refuses_production_without_running_external_programs(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('drivehub:https')->assertFailed();
    }

    public function test_https_helper_refuses_to_signal_a_foreign_pid(): void
    {
        if (PHP_OS_FAMILY !== 'Windows') {
            $this->markTestSkipped('The local HTTPS helper is Windows-only.');
        }
        $directory = sys_get_temp_dir().'/drivehub-https-guard-'.Str::uuid();
        $originalStorage = storage_path();
        foreach (['storage/app/private/local-https', 'laragon/bin/nginx/nginx-1.0.0', 'laragon/bin/git/mingw64/bin'] as $path) {
            File::makeDirectory($directory.'/'.$path, 0700, true);
        }
        file_put_contents($directory.'/storage/app/private/local-https/nginx.pid', (string) getmypid());
        touch($directory.'/laragon/bin/nginx/nginx-1.0.0/nginx.exe');
        touch($directory.'/laragon/bin/git/mingw64/bin/openssl.exe');
        $this->app->useStoragePath($directory.'/storage');
        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('PID HTTPS mengarah ke proses lain');
            $this->artisan('drivehub:https', ['--host' => '127.0.0.1', '--laragon' => $directory.'/laragon', '--stop' => true])->run();
        } finally {
            $this->app->useStoragePath($originalStorage);
            File::deleteDirectory($directory);
        }
    }
}
