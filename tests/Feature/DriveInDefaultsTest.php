<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class DriveInDefaultsTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-11-30 06:00:00 Asia/Jakarta');
    }

    private function history(Driver $driver, Passenger $passenger, int $order, string $phase = 'departure', bool $confirmed = true, string $status = 'completed'): int
    {
        $time = now('UTC')->subDays(30 - $order);
        $session = DB::table('work_sessions')->insertGetId(['driver_id' => $driver->id, 'service_date' => $time->toDateString(), 'status' => $status, 'created_by_user_id' => $driver->user_id]);
        $service = DB::table('work_session_services')->insertGetId(['work_session_id' => $session, 'phase' => $phase, 'passenger_id' => $passenger->id, 'vehicle_id' => $driver->default_vehicle_id, 'origin_type' => $passenger->default_origin_type, 'selected_by_user_id' => $driver->user_id, 'selected_at' => $time]);
        $events = ['drive_in'];
        if ($confirmed) {
            $events[] = $phase === 'return' ? 'user_dropped_off' : 'user_boarded';
        }
        foreach ($events as $type) {
            DB::table('service_events')->insert(['work_session_service_id' => $service, 'recorded_by_user_id' => $type === 'drive_in' ? $driver->user_id : $passenger->user_id, 'event_type' => $type, 'idempotency_key' => (string) Str::uuid(), 'recorded_at' => $time, 'received_at' => $time, 'latitude' => 0, 'longitude' => 0, 'accuracy_meters' => 5, 'location_captured_at' => $time, 'recorded_offline' => false, 'created_at' => $time]);
        }

        return $service;
    }

    /** @return array<string, mixed> */
    private function gps(): array
    {
        return ['latitude' => 0, 'longitude' => 0, 'accuracy_meters' => 5, 'captured_at' => now('UTC')->format('Y-m-d\TH:i:s.v\Z'), 'idempotency_key' => (string) Str::uuid()];
    }

    public function test_latest_completed_default_wins_over_temporary_unconfirmed_cancelled_and_other_driver_choices(): void
    {
        $driver = Driver::factory()->create();
        $first = Passenger::factory()->create(['default_driver_id' => $driver->id]);
        $recent = Passenger::factory()->create(['default_driver_id' => $driver->id]);
        $temporary = Passenger::factory()->create();
        $this->history($driver, $first, 1);
        $this->history($driver, $recent, 2);
        $this->history($driver, $temporary, 3);
        $this->history($driver, $first, 4, confirmed: false);
        $this->history($driver, $first, 5, status: 'cancelled');
        $this->history(Driver::factory()->create(), $first, 6);
        $this->actingAs($driver->user);
        $this->getJson('/api/v1/portal/departure/options')->assertOk()->assertJsonPath('data.preferred_passenger_id', (string) $recent->id)->assertJsonPath('data.passengers.0.is_default', true);
        $this->travel(1)->days();
        $this->getJson('/api/v1/portal/departure/options')->assertOk()->assertJsonPath('data.preferred_passenger_id', (string) $recent->id);
        $this->assertSame($driver->id, $recent->fresh()->default_driver_id);
        $this->assertDatabaseCount('work_session_services', 6);
    }

    public function test_changed_assignments_and_inactive_users_are_not_used_as_defaults(): void
    {
        $driver = Driver::factory()->create();
        $first = Passenger::factory()->create(['default_driver_id' => $driver->id]);
        $removed = Passenger::factory()->create(['default_driver_id' => $driver->id]);
        $inactive = Passenger::factory()->create(['default_driver_id' => $driver->id]);
        $this->history($driver, $first, 1);
        $this->history($driver, $removed, 2);
        $this->history($driver, $inactive, 3);
        $removed->update(['default_driver_id' => Driver::factory()->create()->id]);
        $inactive->user->forceFill(['is_active' => false])->save();
        $this->actingAs($driver->user);
        $response = $this->getJson('/api/v1/portal/departure/options')->assertOk()->assertJsonPath('data.preferred_passenger_id', (string) $first->id);
        $this->assertFalse(collect($response->json('data.passengers'))->firstWhere('id', (string) $removed->id)['is_default']);
        $this->assertNull(collect($response->json('data.passengers'))->firstWhere('id', (string) $inactive->id));
    }

    public function test_busy_default_is_not_recommended_and_no_history_does_not_promote_nondefault_users(): void
    {
        $driver = Driver::factory()->create();
        $recent = Passenger::factory()->create(['default_driver_id' => $driver->id]);
        $this->history($driver, $recent, 1);
        $this->history(Driver::factory()->create(), $recent, 2, confirmed: false, status: 'open');
        $this->actingAs($driver->user);
        $response = $this->getJson('/api/v1/portal/departure/options')->assertOk()->assertJsonPath('data.preferred_passenger_id', null);
        $this->assertFalse(collect($response->json('data.passengers'))->firstWhere('id', (string) $recent->id)['available']);
        $this->assertTrue(collect($response->json('data.vehicles'))->firstWhere('id', (string) $driver->default_vehicle_id)['is_default']);
        $this->flushSession();
        $this->actingAs(Driver::factory()->create()->user);
        $this->getJson('/api/v1/portal/departure/options')->assertOk()->assertJsonPath('data.preferred_passenger_id', null)->assertJsonPath('data.passengers.0.is_default', false);
    }

    public function test_return_uses_its_own_confirmed_history_and_current_vehicle(): void
    {
        $driver = Driver::factory()->create();
        $morning = Passenger::factory()->create(['default_driver_id' => $driver->id]);
        $returnUser = Passenger::factory()->mess()->create(['default_driver_id' => $driver->id]);
        $this->history($driver, $returnUser, 1, 'return');
        $this->history($driver, $morning, 2, 'departure');
        Location::factory()->create(['latitude' => 0, 'longitude' => 0]);
        $this->actingAs($driver->user);
        $session = $this->postJson('/api/v1/portal/clock-in', $this->gps())->assertCreated()->json('data.work_session_id');
        $departure = $this->postJson('/api/v1/portal/departure/drive-in', $this->gps() + ['work_session_id' => $session, 'passenger_id' => $morning->id, 'vehicle_id' => $driver->default_vehicle_id, 'origin_type' => 'AST'])->assertCreated()->json('data.id');
        $this->flushSession();
        $this->actingAs($morning->user);
        $this->postJson('/api/v1/portal/services/'.$departure.'/board', $this->gps())->assertCreated();
        $this->flushSession();
        $this->actingAs($driver->user);
        $this->getJson('/api/v1/portal/return/options?work_session_id='.$session)->assertOk()->assertJsonPath('data.preferred_passenger_id', (string) $returnUser->id)->assertJsonPath('data.default_vehicle_id', (string) $driver->default_vehicle_id);
    }

    public function test_future_and_invalid_confirmation_order_are_not_history_recommendations(): void
    {
        $driver = Driver::factory()->create();
        $first = Passenger::factory()->create(['default_driver_id' => $driver->id]);
        $other = Passenger::factory()->create(['default_driver_id' => $driver->id]);
        $this->history($driver, $first, 1);
        $future = $this->history($driver, $other, 2);
        DB::table('service_events')->where('work_session_service_id', $future)->update(['recorded_at' => now('UTC')->addHour()]);
        $invalid = $this->history($driver, $other, 3);
        DB::table('service_events')->where('work_session_service_id', $invalid)->where('event_type', 'user_boarded')->update(['recorded_at' => now('UTC')->subDays(29)]);
        $this->actingAs($driver->user);
        $this->getJson('/api/v1/portal/departure/options')->assertOk()->assertJsonPath('data.preferred_passenger_id', (string) $first->id);
    }
}
