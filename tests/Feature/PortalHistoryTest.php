<?php

namespace Tests\Feature;

use App\Models\AttendanceRevision;
use App\Models\Driver;
use App\Models\Passenger;
use App\Models\User;
use App\Models\WorkSession;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class PortalHistoryTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-11-30 23:00:00 Asia/Jakarta');
    }

    public function test_authentication_and_role_protect_live_history_and_account(): void
    {
        $this->withoutVite();
        $this->getJson('/api/v1/portal/history')->assertUnauthorized();
        $this->get('/driver/riwayat')->assertRedirect(route('login', ['next' => '/driver/riwayat']));
        $this->get('/user/akun')->assertRedirect(route('login', ['next' => '/user/akun']));

        $this->actingAs(User::factory()->ga()->create());
        $this->getJson('/api/v1/portal/history')->assertForbidden();

        $this->flushSession();
        $this->actingAs(User::factory()->driver()->create());
        $this->get('/driver/riwayat')->assertOk()->assertViewIs('app');
        $this->get('/driver/akun')->assertOk()->assertViewIs('app');
        $this->get('/user/riwayat')->assertForbidden();
        $this->getJson('/api/v1/portal/history')->assertOk()->assertJsonCount(0, 'data.days');
        $this->getJson('/api/v1/portal/history?start=2026-11-21&end=2026-11-20&page=0')
            ->assertUnprocessable()->assertJsonValidationErrors(['end', 'page']);
        $this->getJson('/api/v1/portal/history?start=2026-11-20')
            ->assertUnprocessable()->assertJsonValidationErrors('end');
    }

    public function test_driver_paginates_own_work_days_and_sees_recognized_times_and_latest_correction(): void
    {
        $driver = Driver::factory()->create();
        foreach (range(13, 20) as $day) {
            $latest = WorkSession::factory()->for($driver)->create([
                'service_date' => "2026-11-{$day}",
                'status' => 'completed',
                'recognized_start_at' => "2026-11-{$day}T00:00:00Z",
                'recognized_end_at' => "2026-11-{$day}T12:00:00Z",
                'recognized_duration_minutes' => 720,
            ]);
        }
        AttendanceRevision::factory()->for($latest)->create([
            'before_start_at' => '2026-11-20T00:00:00Z',
            'before_end_at' => '2026-11-20T12:10:00Z',
            'after_start_at' => $latest->recognized_start_at,
            'after_end_at' => $latest->recognized_end_at,
            'after_duration_minutes' => 720,
            'notes' => 'Catatan internal GA',
        ]);
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-21', 'status' => 'cancelled']);
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-10-31']);
        WorkSession::factory()->create(['service_date' => '2026-11-22', 'recognized_duration_minutes' => 999]);

        $this->actingAs($driver->user);
        $this->getJson('/api/v1/portal/history?driver_id=2')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(7, 'data.days')
            ->assertJsonPath('data.days.0.day', '2026-11-20')
            ->assertJsonPath('data.days.0.attendance.end_at', '2026-11-20T12:00:00.000000Z')
            ->assertJsonPath('data.days.0.attendance.correction.previous_end_at', '2026-11-20T12:10:00.000000Z')
            ->assertJsonPath('data.total_work_days', 8)
            ->assertJsonPath('data.total_minutes', 5760)
            ->assertJsonPath('data.page_count', 2)
            ->assertDontSee('Catatan internal GA');
        $this->getJson('/api/v1/portal/history?page=2')->assertOk()
            ->assertJsonCount(1, 'data.days')->assertJsonPath('data.days.0.day', '2026-11-13')
            ->assertJsonPath('data.total_minutes', 5760);
        $this->getJson('/api/v1/portal/history?start=2026-10-31&end=2026-10-31')->assertOk()
            ->assertJsonCount(1, 'data.days')->assertJsonPath('data.days.0.day', '2026-10-31')
            ->assertJsonPath('data.days.0.attendance.duration_minutes', null)
            ->assertJsonPath('data.total_work_days', 0);
    }

    public function test_user_history_groups_only_own_services_and_keeps_approval_distinct_from_confirmation(): void
    {
        $passenger = Passenger::factory()->create();
        $firstSession = WorkSession::factory()->create(['service_date' => '2026-11-19']);
        $otherSession = WorkSession::factory()->create(['service_date' => '2026-11-19']);
        $outboundId = $this->createService($firstSession, $passenger, 'departure', [
            'driver_name' => 'Driver Saat Berangkat', 'plate_number' => 'H 1234 AST',
        ]);
        $this->createService($firstSession, Passenger::factory()->create(), 'return');
        $returnId = $this->createService($otherSession, $passenger, 'return');
        DB::table('boarding_exceptions')->insert([
            'work_session_service_id' => $outboundId,
            'approved_by_user_id' => User::factory()->ga()->create()->id,
            'approved_at' => '2026-11-19 00:30:00',
            'reason' => 'Catatan internal pengecualian',
        ]);
        DB::table('service_events')->insert([
            'work_session_service_id' => $returnId,
            'recorded_by_user_id' => $passenger->user_id,
            'event_type' => 'user_dropped_off',
            'idempotency_key' => (string) Str::uuid(),
            'recorded_at' => '2026-11-19 10:00:00',
            'received_at' => '2026-11-19 10:00:00',
            'location_captured_at' => '2026-11-19 10:00:00',
            'created_at' => '2026-11-19 10:00:00',
            'latitude' => -7,
            'longitude' => 110,
            'accuracy_meters' => 10,
        ]);

        $this->actingAs($passenger->user)->getJson('/api/v1/portal/history?passenger_id=2')->assertOk()
            ->assertJsonCount(1, 'data.days')
            ->assertJsonPath('data.days.0.attendance', null)
            ->assertJsonCount(2, 'data.days.0.services')
            ->assertJsonPath('data.days.0.services.0.driver_name', 'Driver Saat Berangkat')
            ->assertJsonPath('data.days.0.services.0.plate_number', 'H 1234 AST')
            ->assertJsonPath('data.days.0.services.0.confirmed_at', null)
            ->assertJsonPath('data.days.0.services.0.boarding_approved_at', '2026-11-19T00:30:00.000000Z')
            ->assertJsonPath('data.days.0.services.1.id', (string) $returnId)
            ->assertJsonPath('data.days.0.services.1.confirmed_at', '2026-11-19T10:00:00.000000Z')
            ->assertJsonMissingPaths(['data.days.0.services.0.reason', 'data.days.0.services.1.latitude'])
            ->assertDontSee('Catatan internal pengecualian');
    }

    /** @param array<string, string> $snapshot */
    private function createService(WorkSession $session, Passenger $passenger, string $phase, array $snapshot = []): int
    {
        return DB::table('work_session_services')->insertGetId([
            'work_session_id' => $session->id,
            'phase' => $phase,
            'passenger_id' => $passenger->id,
            'vehicle_id' => $session->driver->default_vehicle_id,
            'origin_type' => 'AST',
            'selected_by_user_id' => $session->driver->user_id,
            'selected_at' => '2026-11-19 00:00:00',
            'selection_snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
        ]);
    }
}
