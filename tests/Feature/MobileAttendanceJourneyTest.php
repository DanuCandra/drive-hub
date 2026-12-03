<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MobileAttendanceJourneyTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    /** @return array<string, mixed> */
    private function gps(): array
    {
        return ['latitude' => 0, 'longitude' => 0, 'accuracy_meters' => 5, 'captured_at' => now('UTC')->format('Y-m-d\TH:i:s.v\Z'), 'idempotency_key' => (string) Str::uuid()];
    }

    /** @return array<string, array{string, int}> */
    public static function origins(): array
    {
        return ['AST' => ['AST', 1155], 'MESS' => ['MESS', 1125]];
    }

    #[DataProvider('origins')]
    public function test_complete_overnight_journey_keeps_different_users_and_manual_attendance_separate(string $origin, int $minutes): void
    {
        $this->travelTo($origin === 'MESS' ? '2026-11-30 05:45:00 Asia/Jakarta' : '2026-11-30 05:20:00 Asia/Jakarta');
        $driver = Driver::factory()->create();
        $site = Location::factory()->create(['latitude' => 0, 'longitude' => 0, 'type' => $origin, 'clock_in_time' => $origin === 'MESS' ? '06:00:00' : '05:30:00']);
        [$morning, $evening] = Passenger::factory()->count(2)->create(['default_driver_id' => $driver->id, 'default_origin_type' => $origin, 'mess_location_id' => $origin === 'MESS' ? $site->id : null])->all();
        $this->actingAs($driver->user);
        $session = $this->postJson('/api/v1/portal/clock-in', $this->gps())->assertCreated()->json('data.work_session_id');
        $selection = ['work_session_id' => $session, 'vehicle_id' => $driver->default_vehicle_id, 'origin_type' => $origin, 'mess_location_id' => $morning->mess_location_id];
        $departure = $this->postJson('/api/v1/portal/departure/drive-in', $this->gps() + $selection + ['passenger_id' => $morning->id])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/portal/return/drive-in', $this->gps() + $selection + ['passenger_id' => $evening->id])->assertConflict();

        $this->flushSession();
        $this->actingAs($evening->user);
        $this->postJson('/api/v1/portal/services/'.$departure.'/board', $this->gps())->assertNotFound();
        $this->flushSession();
        $this->actingAs($morning->user);
        $this->travelTo('2026-11-30 06:05:00 Asia/Jakarta');
        $this->postJson('/api/v1/portal/services/'.$departure.'/board', $this->gps())->assertCreated();

        $this->flushSession();
        $this->actingAs($driver->user);
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.attendance.can_start_return', true);
        $this->travelTo('2026-11-30 23:40:00 Asia/Jakarta');
        $return = $this->postJson('/api/v1/portal/return/drive-in', $this->gps() + $selection + ['passenger_id' => $evening->id])->assertCreated()->json('data.id');
        $this->postJson('/api/v1/portal/sessions/'.$session.'/notes', ['phase' => 'return', 'body' => 'Kepulangan melewati tengah malam.', 'idempotency_key' => (string) Str::uuid()])->assertCreated();
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.attendance.can_clock_out', false);

        $this->flushSession();
        $this->actingAs($morning->user);
        $this->postJson('/api/v1/portal/services/'.$return.'/drop-off', $this->gps())->assertNotFound();
        $this->flushSession();
        $this->actingAs($evening->user);
        $this->getJson('/api/v1/portal/overview')->assertJsonCount(1, 'data.services')->assertJsonPath('data.services.0.id', $return)->assertJsonMissingPath('data.services.0.notes');
        $this->travelTo('2026-12-01 00:10:00 Asia/Jakarta');
        $dropoff = $this->gps();
        $this->postJson('/api/v1/portal/services/'.$return.'/drop-off', $dropoff)->assertCreated();
        $this->postJson('/api/v1/portal/services/'.$return.'/drop-off', $dropoff)->assertOk()->assertJsonPath('data.replayed', true);
        $this->assertDatabaseMissing('attendance_events', ['event_type' => 'clock_out']);

        $this->flushSession();
        $this->actingAs($driver->user);
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.attendance.can_clock_out', true)->assertJsonCount(2, 'data.services');
        $this->travelTo('2026-12-01 00:45:59 Asia/Jakarta');
        $clockOut = $this->gps();
        $url = '/api/v1/portal/sessions/'.$session.'/clock-out';
        $this->postJson($url, $clockOut)->assertCreated()->assertJsonPath('data.duration_minutes', $minutes)->assertJsonPath('data.location_status', 'inside');
        $this->postJson($url, $clockOut)->assertOk()->assertJsonPath('data.replayed', true);
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.attendance', null)->assertJsonCount(0, 'data.services');
        $this->assertDatabaseHas('work_sessions', ['id' => $session, 'service_date' => '2026-11-30', 'status' => 'completed', 'recognized_duration_minutes' => $minutes]);
        $this->assertDatabaseCount('attendance_events', 2);
        $this->assertDatabaseCount('service_events', 4);
        $this->assertDatabaseHas('attendance_notes', ['work_session_id' => $session, 'phase' => 'return', 'body' => 'Kepulangan melewati tengah malam.']);
    }
}
