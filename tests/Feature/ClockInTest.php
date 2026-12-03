<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Location;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ClockInTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo(CarbonImmutable::parse('2026-11-28 05:45:00', 'Asia/Jakarta'));
    }

    /** @return array<string, mixed> */
    private function fix(): array
    {
        return ['latitude' => 0, 'longitude' => 0, 'accuracy_meters' => 5,
            'captured_at' => now('UTC')->format('Y-m-d\TH:i:s.v\Z'), 'idempotency_key' => (string) Str::uuid()];
    }

    private function site(string $type = 'AST'): Location
    {
        return Location::factory()->create(['latitude' => 0, 'longitude' => 0, 'type' => $type, 'clock_in_time' => $type === 'AST' ? '05:30:00.0000000' : '06:00:00.0000000']);
    }

    public function test_live_home_requires_driver_role_and_loads_the_authenticated_app(): void
    {
        $this->withoutVite();
        $this->actingAs(User::factory()->passenger()->create());
        $this->get('/driver/beranda')->assertForbidden();
        $this->get('/driver/layanan')->assertForbidden();
        $this->get('/user/beranda')->assertOk()->assertViewIs('app');

        $this->flushSession();
        $this->actingAs(Driver::factory()->create()->user);
        $this->get('/driver/beranda')->assertOk()->assertViewIs('app')->assertSee('id="app"', false);
        $this->get('/driver/layanan')->assertOk()->assertViewIs('app');
        $this->get('/user/beranda')->assertForbidden();
    }

    public function test_only_active_drivers_with_profiles_can_clock_in(): void
    {
        $this->postJson('/api/v1/portal/clock-in', $this->fix())->assertUnauthorized();
        foreach (['it', 'ga', 'user'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->postJson('/api/v1/portal/clock-in', $this->fix())->assertForbidden();
        }
        $this->flushSession();
        $this->actingAs(User::factory()->driver()->create());
        $this->postJson('/api/v1/portal/clock-in', $this->fix())->assertUnprocessable();
        $this->flushSession();
        $this->actingAs(Driver::factory()->create()->user->forceFill(['is_active' => false]));
        $this->postJson('/api/v1/portal/clock-in', $this->fix())->assertUnauthorized();
        $this->assertDatabaseCount('attendance_events', 0);
    }

    /** @return array<string, array{string, string, string}> */
    public static function clockTimes(): array
    {
        return [
            'AST opens' => ['AST', '05:15:00', '05:30:00'],
            'AST within opening window' => ['AST', '05:20:00', '05:30:00'],
            'AST exact' => ['AST', '05:30:00', '05:30:00'],
            'AST late' => ['AST', '05:45:27', '05:45:27'],
            'MESS early' => ['MESS', '05:45:00', '06:00:00'],
            'MESS late' => ['MESS', '06:12:35', '06:12:35'],
        ];
    }

    #[DataProvider('clockTimes')]
    public function test_clock_in_keeps_actual_evidence_and_applies_the_site_standard(string $type, string $actual, string $expected): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-28 '.$actual, 'Asia/Jakarta'));
        $driver = Driver::factory()->create();
        $this->actingAs($driver->user);
        $location = $this->site($type);
        $payload = $this->fix();
        $response = $this->postJson('/api/v1/portal/clock-in', $payload)->assertCreated()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('data.replayed', false)
            ->assertJsonPath('data.location.type', $type)
            ->assertJsonPath('data.recorded_at', now('UTC')->toISOString())
            ->assertJsonPath('data.recognized_start_at', CarbonImmutable::parse('2026-11-28 '.$expected, 'Asia/Jakarta')->toISOString());
        $session = DB::table('work_sessions')->first();
        $event = DB::table('attendance_events')->first();
        $this->assertSame('2026-11-28', $session->service_date);
        $this->assertSame('open', $session->status);
        $this->assertNull($session->recognized_end_at);
        $this->assertNull($session->recognized_duration_minutes);
        $this->assertSame($session->recognized_start_at, $session->calculated_start_at);
        $this->assertSame($driver->id, (int) $session->driver_id);
        $this->assertSame($location->id, (int) $event->location_id);
        $this->assertSame($payload['idempotency_key'], $event->idempotency_key);
        $this->assertEquals(0, $event->latitude);
        $this->assertEquals(5, $event->accuracy_meters);
        $this->assertFalse((bool) $event->recorded_offline);
        $this->assertSame($location->name, json_decode($event->location_snapshot, true)['name']);
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertDatabaseCount('early_attendance_requests', 0);
        $this->assertDatabaseCount('service_events', 0);
        $this->getJson('/api/v1/portal/overview')->assertOk()
            ->assertJsonPath('data.attendance.id', $response->json('data.work_session_id'))
            ->assertJsonPath('data.attendance.clock_in_at', $response->json('data.recorded_at'))
            ->assertJsonPath('data.attendance.start_at', $response->json('data.recognized_start_at'));
    }

    public function test_location_configuration_is_used_and_frozen_without_a_driver_site_binding(): void
    {
        $this->actingAs(Driver::factory()->create()->user);
        $location = $this->site('MESS');
        $location->update(['clock_in_time' => '07:10:00', 'clock_in_window_minutes' => 90, 'name' => 'MESS A']);
        $fix = $this->fix();
        $first = $this->postJson('/api/v1/portal/clock-in', $fix)->assertCreated();
        $this->assertSame('2026-11-28T00:10:00.000000Z', $first->json('data.recognized_start_at'));
        $location->update(['name' => 'MESS B', 'radius_meters' => 20, 'clock_in_time' => '08:00:00', 'clock_in_window_minutes' => 0]);
        $this->travel(5)->minutes();
        $this->postJson('/api/v1/portal/clock-in', $fix)->assertOk()->assertJsonPath('data.replayed', true)
            ->assertJsonPath('data.location.name', 'MESS A')->assertJsonPath('data.recorded_at', $first->json('data.recorded_at'))
            ->assertJsonPath('data.recognized_start_at', $first->json('data.recognized_start_at'));
        $this->assertDatabaseCount('work_sessions', 1);
        $this->assertDatabaseCount('attendance_events', 1);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_normal_clock_in_before_the_location_opens_does_not_create_attendance(): void
    {
        $this->travelTo('2026-11-28 05:14:59 Asia/Jakarta');
        $this->actingAs(Driver::factory()->create()->user);
        $this->site();

        $this->postJson('/api/v1/portal/clock-in', $this->fix())->assertUnprocessable()
            ->assertJsonPath('errors.clock_in.0', 'Absen Masuk dibuka pukul 05.15.');

        $this->assertDatabaseCount('work_sessions', 0);
        $this->assertDatabaseCount('attendance_events', 0);
    }

    public function test_server_refuses_outside_uncertain_unconfigured_and_stale_positions_without_writes(): void
    {
        $this->actingAs(Driver::factory()->create()->user);
        $this->postJson('/api/v1/portal/clock-in', $this->fix())->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->site();
        $this->postJson('/api/v1/portal/clock-in', array_replace($this->fix(), ['latitude' => .01]))->assertUnprocessable()->assertJsonValidationErrors('location');
        $this->postJson('/api/v1/portal/clock-in', array_replace($this->fix(), ['accuracy_meters' => 1000]))->assertUnprocessable()->assertJsonValidationErrors('location');
        foreach ([-61, 11] as $seconds) {
            $this->postJson('/api/v1/portal/clock-in', array_replace($this->fix(), ['captured_at' => now('UTC')->addSeconds($seconds)->format('Y-m-d\TH:i:s.v\Z')]))
                ->assertUnprocessable()->assertJsonValidationErrors('captured_at');
        }
        $this->assertDatabaseCount('work_sessions', 0);
        $this->assertDatabaseCount('attendance_events', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_driver_cannot_supply_site_approval_effective_time_or_another_driver(): void
    {
        $this->actingAs(Driver::factory()->create()->user);
        $this->site();
        $this->postJson('/api/v1/portal/clock-in', $this->fix() + ['driver_id' => 123, 'location_id' => 1, 'inside_radius' => true, 'recognized_start_at' => '2026-11-27T22:00:00.000Z'])
            ->assertUnprocessable()->assertJsonValidationErrors(['driver_id', 'location_id', 'inside_radius', 'recognized_start_at']);
        $this->postJson('/api/v1/portal/clock-in', array_replace($this->fix(), ['idempotency_key' => 'bad']))->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->assertDatabaseCount('work_sessions', 0);
    }

    public function test_duplicate_and_changed_payloads_never_replace_original_evidence(): void
    {
        $this->actingAs(Driver::factory()->create()->user);
        $this->site();
        $fix = $this->fix();
        $this->postJson('/api/v1/portal/clock-in', $fix)->assertCreated();
        $this->postJson('/api/v1/portal/clock-in', $this->fix())->assertConflict();
        $this->postJson('/api/v1/portal/clock-in', array_replace($fix, ['accuracy_meters' => 6]))->assertConflict();
        $this->flushSession();
        $this->actingAs(Driver::factory()->create()->user);
        $this->postJson('/api/v1/portal/clock-in', $fix)->assertConflict();
        $this->assertDatabaseCount('work_sessions', 1);
        $this->assertDatabaseCount('attendance_events', 1);
    }

    public function test_an_open_session_from_yesterday_blocks_another_clock_in(): void
    {
        $this->actingAs(Driver::factory()->create()->user);
        $this->site();
        $this->postJson('/api/v1/portal/clock-in', $this->fix())->assertCreated();
        $this->travel(1)->days();
        $this->postJson('/api/v1/portal/clock-in', $this->fix())->assertConflict();
        $this->assertDatabaseCount('work_sessions', 1);
    }

    public function test_a_closed_session_blocks_the_same_day_but_allows_the_next_day(): void
    {
        $this->actingAs(Driver::factory()->create()->user);
        $this->site();
        $this->postJson('/api/v1/portal/clock-in', $this->fix())->assertCreated();
        DB::table('work_sessions')->update(['status' => 'completed']);
        $this->postJson('/api/v1/portal/clock-in', $this->fix())->assertConflict();
        $this->travel(1)->days();
        $this->postJson('/api/v1/portal/clock-in', $this->fix())->assertCreated();
        $this->assertDatabaseCount('work_sessions', 2);
    }

    public function test_failure_to_record_audit_rolls_back_the_whole_clock_in(): void
    {
        $this->actingAs(Driver::factory()->create()->user);
        $this->site();
        AuditLog::creating(function (): void {
            throw new RuntimeException('Audit unavailable');
        });
        try {
            $this->postJson('/api/v1/portal/clock-in', $this->fix())->assertServerError();
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertDatabaseCount('work_sessions', 0);
        $this->assertDatabaseCount('attendance_events', 0);
    }
}
