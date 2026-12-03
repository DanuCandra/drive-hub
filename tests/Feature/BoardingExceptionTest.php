<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class BoardingExceptionTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo('2026-12-02 06:00:00 Asia/Jakarta');
    }

    /** @return array<string, mixed> */
    private function gps(): array
    {
        return ['latitude' => 0, 'longitude' => 0, 'accuracy_meters' => 5, 'captured_at' => now('UTC')->format('Y-m-d\TH:i:s.v\Z'), 'idempotency_key' => (string) Str::uuid()];
    }

    /** @return array{Driver, Passenger, string, string, array<string, mixed>} */
    private function departure(): array
    {
        $driver = Driver::factory()->create();
        $user = Passenger::factory()->create(['default_driver_id' => $driver->id]);
        Location::factory()->create(['latitude' => 0, 'longitude' => 0]);
        $this->actingAs($driver->user);
        $session = $this->postJson('/api/v1/portal/clock-in', $this->gps())->assertCreated()->json('data.work_session_id');
        $selection = ['work_session_id' => $session, 'passenger_id' => $user->id, 'vehicle_id' => $driver->default_vehicle_id, 'origin_type' => 'AST'];
        $departure = $this->postJson('/api/v1/portal/departure/drive-in', $this->gps() + $selection)->assertCreated()->json('data.id');

        return [$driver, $user, $session, $departure, $selection];
    }

    public function test_approval_unlocks_return_and_preserves_missing_boarding_evidence(): void
    {
        [$driver, $user, $session, $departure, $selection] = $this->departure();
        $before = DB::table('attendance_events')->first();
        $admin = User::factory()->ga()->create();
        foreach (['attendance.view', 'attendance.review'] as $ability) {
            DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => $ability]);
        }
        $this->flushSession();
        $this->actingAs($admin);
        $detail = '/api/v1/admin/attendance/'.$session;
        $reason = 'User tidak dapat mengakses aplikasi.';
        $revision = $this->getJson($detail)->assertOk()
            ->assertJsonPath('data.boarding_exception_actions.service_id', $departure)->json('data.boarding_exception_actions.revision');

        $approved = $this->postJson($detail.'/boarding-exception', ['revision' => $revision, 'reason' => $reason])->assertCreated()->json('data');

        $this->assertDatabaseHas('boarding_exceptions', ['id' => $approved['id'], 'work_session_service_id' => $departure, 'approved_by_user_id' => $admin->id, 'reason' => $reason]);
        $this->assertDatabaseHas('audit_logs', ['actor_user_id' => $admin->id, 'subject_id' => $departure, 'action' => 'service.departure.boarding_exception_authorized']);
        $this->getJson($detail)->assertOk()->assertJsonPath('data.services.0.boarded_at', null)
            ->assertJsonPath('data.services.0.boarding_exception.approved_at', $approved['approved_at'])
            ->assertJsonPath('data.services.0.boarding_exception.reason', $reason)
            ->assertJsonPath('data.boarding_exception_actions.revision', null)->assertJsonCount(2, 'data.timeline');
        $this->postJson($detail.'/boarding-exception', ['revision' => $revision, 'reason' => $reason])->assertConflict();
        $this->assertDatabaseCount('boarding_exceptions', 1);

        $this->flushSession();
        $this->actingAs($user->user);
        $this->getJson('/api/v1/portal/overview')->assertOk()->assertJsonPath('data.services.0.can_confirm_boarding', false)
            ->assertJsonPath('data.services.0.boarded_at', null)->assertJsonPath('data.services.0.boarding_exception_approved_at', $approved['approved_at'])
            ->assertJsonMissing(['reason' => $reason]);
        $this->postJson('/api/v1/portal/services/'.$departure.'/board', $this->gps())->assertConflict();

        $this->flushSession();
        $this->actingAs($driver->user);
        $this->getJson('/api/v1/portal/overview')->assertJsonPath('data.attendance.can_start_return', true);
        $this->getJson('/api/v1/portal/return/options?work_session_id='.$session)->assertOk();
        $return = $this->postJson('/api/v1/portal/return/drive-in', $this->gps() + $selection)->assertCreated()->json('data.id');
        $snapshot = json_decode(DB::table('work_session_services')->find($return)->selection_snapshot, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame((int) $approved['id'], $snapshot['boarding_exception_id']);
        $this->assertArrayNotHasKey('boarding_event_id', $snapshot);
        $this->assertDatabaseMissing('service_events', ['event_type' => 'user_boarded']);
        $this->assertEquals($before, DB::table('attendance_events')->first());
    }

    public function test_approval_requires_review_permission_and_a_valid_reason(): void
    {
        [, , $session] = $this->departure();
        $detail = '/api/v1/admin/attendance/'.$session;
        $this->postJson($detail.'/boarding-exception', [])->assertForbidden();

        $this->flushSession();
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'attendance.view']);
        $this->actingAs(User::factory()->ga()->create());
        $this->getJson($detail)->assertOk()->assertJsonPath('data.boarding_exception_actions.revision', null);
        $this->postJson($detail.'/boarding-exception', [])->assertForbidden();

        $this->flushSession();
        $this->actingAs(User::factory()->it()->create());
        $revision = $this->getJson($detail)->json('data.boarding_exception_actions.revision');
        $this->postJson($detail.'/boarding-exception', ['reason' => '   ', 'revision' => $revision])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->postJson($detail.'/boarding-exception', ['reason' => 'Alasan', 'revision' => str_repeat('0', 64)])->assertConflict();
        $this->assertDatabaseCount('boarding_exceptions', 0);
    }

    public function test_real_boarding_prevents_approval_from_a_stale_admin_view(): void
    {
        [, $user, $session, $departure] = $this->departure();
        $detail = '/api/v1/admin/attendance/'.$session;
        $admin = User::factory()->it()->create();
        $this->flushSession();
        $this->actingAs($admin);
        $revision = $this->getJson($detail)->json('data.boarding_exception_actions.revision');
        $this->flushSession();
        $this->actingAs($user->user);
        $this->postJson('/api/v1/portal/services/'.$departure.'/board', $this->gps())->assertCreated();
        $this->flushSession();
        $this->actingAs($admin);

        $this->postJson($detail.'/boarding-exception', ['reason' => 'User belum melapor.', 'revision' => $revision])->assertConflict();

        $this->assertDatabaseCount('boarding_exceptions', 0);
        $this->assertDatabaseHas('service_events', ['event_type' => 'user_boarded', 'recorded_by_user_id' => $user->user_id]);
    }
}
