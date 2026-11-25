<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Passenger;
use App\Models\ServiceStandard;
use App\Models\User;
use App\Models\WorkSession;
use App\Models\WorkSessionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AttendanceEngineTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo(CarbonImmutable::parse('2026-11-23T05:00:00+07:00'));
    }

    public static function categories(): array
    {
        return [
            'AST to AST' => ['AST', 'AST', '2026-11-22T22:25:00.000000Z', '2026-11-23T12:45:00.000000Z', 860],
            'AST to MESS' => ['AST', 'MESS', '2026-11-22T22:25:00.000000Z', '2026-11-23T12:00:00.000000Z', 815],
            'MESS to AST' => ['MESS', 'AST', '2026-11-22T22:55:00.000000Z', '2026-11-23T12:45:00.000000Z', 830],
            'MESS to MESS' => ['MESS', 'MESS', '2026-11-22T22:55:00.000000Z', '2026-11-23T12:00:00.000000Z', 785],
        ];
    }

    #[DataProvider('categories')]
    public function test_v5_formulas_use_actual_confirmation_and_independent_return_destination(string $origin, string $destination, string $start, string $end, int $minutes): void
    {
        $setup = $this->scenario($origin);
        $session = $this->start($setup);
        $this->board($setup['passenger'], $session, '2026-11-23T05:55:00+07:00');
        $this->selectReturn($setup, $session, $setup['passenger'], $destination);
        $this->dropOff($setup['passenger'], $session, '2026-11-23T19:00:00+07:00');

        $this->actingAs($setup['driver']->user)->getJson('/api/v1/attendance/sessions/'.$session->id)
            ->assertOk()->assertJsonPath('data.calculated.start_at', $start)
            ->assertJsonPath('data.calculated.end_at', $end)->assertJsonPath('data.calculated.duration_minutes', $minutes)
            ->assertJsonPath('data.recognized.start_at', $start)->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.missing_confirmations.departure', false)->assertJsonPath('data.missing_confirmations.return', false);
        $this->assertDatabaseCount('service_confirmations', 2);
        $this->assertDatabaseHas('work_sessions', ['id' => $session->id, 'calculated_duration_minutes' => $minutes, 'formula_version' => 'v5']);
    }

    public function test_return_uses_its_own_user_and_standard_snapshot_without_rewriting_departure(): void
    {
        $setup = $this->scenario();
        $session = $this->start($setup);
        $this->board($setup['passenger'], $session, '2026-11-23T05:55:00+07:00');
        $other = Passenger::factory()->mess()->create([]);
        $standard = ServiceStandard::factory()->mess()->create(['passenger_id' => $other->id, 'return_minutes' => 70]);
        $this->selectReturn($setup, $session, $other, 'AST');
        $standard->update(['return_minutes' => 150]);
        $setup['standard']->update(['outbound_minutes' => 90]);
        $this->dropOff($other, $session, '2026-11-23T19:00:00+07:00');

        $this->actingAs($setup['driver']->user)->getJson('/api/v1/attendance/sessions/'.$session->id)->assertOk()
            ->assertJsonPath('data.calculated.start_at', '2026-11-22T22:25:00.000000Z')
            ->assertJsonPath('data.calculated.end_at', '2026-11-23T13:10:00.000000Z');
        $this->assertDatabaseHas('work_session_services', ['work_session_id' => $session->id, 'phase' => 'departure', 'standard_outbound_minutes' => 30]);
        $this->assertDatabaseHas('work_session_services', ['work_session_id' => $session->id, 'phase' => 'return', 'passenger_id' => $other->id, 'standard_return_minutes' => 70]);
    }

    public function test_return_gate_requires_raw_boarding_or_explicit_authorization_not_a_nonnull_recognized_start(): void
    {
        $setup = $this->scenario();
        $session = $this->start($setup);
        $session->update(['recognized_start_at' => CarbonImmutable::parse('2026-11-23T05:00:00+07:00')]);

        $this->actingAs($setup['driver']->user)->putJson('/api/v1/attendance/sessions/'.$session->id.'/services/return', [
            'passenger_id' => $setup['passenger']->id, 'vehicle_id' => $setup['driver']->default_vehicle_id,
            'destination_type' => 'AST', 'lock_version' => $session->lock_version,
        ])->assertConflict();
        $this->assertDatabaseCount('work_session_services', 1);
        $this->assertDatabaseCount('service_confirmations', 0);
    }

    public function test_authorized_missing_boarding_opens_return_while_preserving_missing_raw_and_automatic_start(): void
    {
        $setup = $this->scenario();
        $session = $this->start($setup);
        $this->travelTo(CarbonImmutable::parse('2026-11-23T18:00:00+07:00'));
        $this->actingAs($setup['it'])->postJson('/api/v1/attendance/sessions/'.$session->id.'/revisions', [
            'lock_version' => $session->lock_version, 'recognized_start_at' => '2026-11-23T05:30:00+07:00',
            'authorize_departure' => true, 'reason' => ' User lupa konfirmasi ', 'evidence' => 'Kronologi diperiksa',
        ])->assertOk()->assertJsonPath('data.return_available', true)
            ->assertJsonPath('data.calculated.start_at', null)->assertJsonPath('data.missing_confirmations.departure', true);
        $this->selectReturn($setup, $session, $setup['passenger'], 'AST');
        $this->dropOff($setup['passenger'], $session, '2026-11-23T19:00:00+07:00');

        $this->actingAs($setup['it'])->getJson('/api/v1/attendance/sessions/'.$session->id)->assertOk()
            ->assertJsonPath('data.recognized.start_at', '2026-11-22T22:30:00.000000Z')
            ->assertJsonPath('data.calculated.start_at', null)->assertJsonPath('data.calculated.duration_seconds', null)
            ->assertJsonPath('data.recognized.duration_minutes', 855)->assertJsonPath('data.missing_confirmations.departure', true);
        $this->assertDatabaseCount('service_confirmations', 1);
        $this->assertDatabaseHas('attendance_reviews', ['action' => 'exceptional_start_authorized']);
        $this->assertDatabaseHas('attendance_revisions', ['reason' => 'User lupa konfirmasi']);
    }

    public function test_ga_permissions_are_explicit_and_do_not_allow_user_impersonation(): void
    {
        $setup = $this->scenario();
        $session = $this->start($setup);
        $ga = User::factory()->ga()->create();
        foreach (['attendance.view', 'attendance.edit', 'attendance.review'] as $ability) {
            $this->assertFalse(Gate::forUser($ga)->allows($ability));
            $this->assertTrue(Gate::forUser($setup['it'])->allows($ability));
        }
        $this->actingAs($ga)->getJson('/api/v1/attendance/sessions')->assertForbidden();
        $this->postJson('/api/v1/attendance/sessions/'.$session->id.'/revisions', [])->assertForbidden();
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'attendance.edit']);
        $revision = ['lock_version' => $session->lock_version, 'recognized_start_at' => '2026-11-23T05:00:00+07:00', 'authorize_departure' => true, 'reason' => 'Pengecualian'];
        $this->postJson('/api/v1/attendance/sessions/'.$session->id.'/revisions', $revision)->assertForbidden();
        $this->assertDatabaseCount('attendance_revisions', 0);
        DB::table('role_permissions')->insert([['role' => 'ga', 'ability' => 'attendance.review'], ['role' => 'ga', 'ability' => 'attendance.view']]);
        $this->postJson('/api/v1/attendance/sessions/'.$session->id.'/revisions', $revision)->assertOk();
        $this->getJson('/api/v1/attendance/sessions')->assertOk()->assertJsonCount(1, 'data');
        $service = $this->service($session, 'departure');
        foreach ([$ga, $setup['it']] as $staff) {
            $this->actingAs($staff)->postJson('/api/v1/attendance/services/'.$service->id.'/confirm', ['lock_version' => $session->fresh()->lock_version, 'idempotency_key' => (string) Str::uuid()])->assertForbidden();
        }
        $this->assertDatabaseCount('service_confirmations', 0);
    }

    public function test_matching_confirmation_replay_is_idempotent_but_new_or_reused_identity_conflicts(): void
    {
        $setup = $this->scenario();
        $session = $this->start($setup);
        $service = $this->service($session, 'departure');
        $key = (string) Str::uuid();
        $url = '/api/v1/attendance/services/'.$service->id.'/confirm';
        $this->travelTo(CarbonImmutable::parse('2026-11-23T06:00:00+07:00'));
        $this->actingAs($setup['passenger']->user)->postJson($url, ['lock_version' => $session->fresh()->lock_version, 'idempotency_key' => $key])->assertCreated();
        $version = $session->fresh()->lock_version;
        $this->travelTo(CarbonImmutable::parse('2026-11-23T06:30:00+07:00'));

        $this->postJson($url, ['lock_version' => $session->fresh()->lock_version, 'idempotency_key' => strtoupper($key)])->assertOk()
            ->assertJsonPath('data.confirmation.confirmed_at', '2026-11-22T23:00:00.000000Z');
        $this->postJson($url, ['lock_version' => $session->fresh()->lock_version, 'idempotency_key' => (string) Str::uuid()])->assertConflict();
        $this->assertSame($version, $session->fresh()->lock_version);
        $this->selectReturn($setup, $session, $setup['passenger'], 'MESS');
        $this->actingAs($setup['passenger']->user)->postJson('/api/v1/attendance/services/'.$this->service($session, 'return')->id.'/confirm', ['lock_version' => $session->fresh()->lock_version, 'idempotency_key' => $key])->assertConflict();
        $this->assertDatabaseCount('service_confirmations', 1);
    }

    public function test_replacement_revokes_previous_user_and_stale_updates_do_not_change_selection(): void
    {
        $setup = $this->scenario();
        $session = $this->start($setup);
        $service = $this->service($session, 'departure');
        $other = Passenger::factory()->create([]);
        ServiceStandard::factory()->create(['passenger_id' => $other->id]);
        $payload = ['lock_version' => $session->lock_version, 'passenger_id' => $other->id, 'vehicle_id' => $setup['driver']->default_vehicle_id, 'origin_type' => 'AST'];
        $this->actingAs($setup['driver']->user)->putJson('/api/v1/attendance/sessions/'.$session->id.'/services/departure', $payload)->assertOk();
        $this->putJson('/api/v1/attendance/sessions/'.$session->id.'/services/departure', $payload)->assertConflict();
        $this->actingAs($setup['passenger']->user)->postJson('/api/v1/attendance/services/'.$service->id.'/confirm', ['lock_version' => $session->fresh()->lock_version, 'idempotency_key' => (string) Str::uuid()])->assertNotFound();
        $this->getJson('/api/v1/attendance/services')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($other->user)->postJson('/api/v1/attendance/services/'.$service->id.'/confirm', ['lock_version' => $session->fresh()->lock_version, 'idempotency_key' => (string) Str::uuid()])->assertCreated();
        $this->assertDatabaseHas('work_session_services', ['id' => $service->id, 'passenger_id' => $other->id]);
        $this->assertDatabaseCount('service_confirmations', 1);
    }

    public function test_user_projection_contains_only_own_phase_without_driver_notes_or_staff_audit(): void
    {
        $setup = $this->scenario();
        $session = $this->start($setup);
        $this->board($setup['passenger'], $session, '2026-11-23T06:00:00+07:00');
        $other = Passenger::factory()->mess()->create([]);
        ServiceStandard::factory()->mess()->create(['passenger_id' => $other->id]);
        $this->selectReturn($setup, $session, $other, 'MESS');
        $this->actingAs($setup['driver']->user)->postJson('/api/v1/attendance/sessions/'.$session->id.'/notes', [
            'lock_version' => $session->fresh()->lock_version, 'phase' => 'departure', 'body' => 'Catatan internal',
        ])->assertOk();

        $this->actingAs($setup['passenger']->user)->getJson('/api/v1/attendance/services')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.phase', 'departure')->assertJsonMissingPath('data.0.recognized')
            ->assertJsonMissingPath('data.0.notes')->assertJsonMissingPath('data.0.revisions')->assertJsonMissingPath('data.0.reviews')
            ->assertDontSee($other->user->name)->assertDontSee('Catatan internal');
        $this->getJson('/api/v1/attendance/sessions/'.$session->id)->assertForbidden();
        $foreignDriver = Driver::factory()->create();
        $this->actingAs($foreignDriver->user)->getJson('/api/v1/attendance/sessions/'.$session->id)->assertNotFound();
    }

    public function test_manual_recognized_override_survives_later_confirmation_and_can_be_reviewed_and_reopened(): void
    {
        $setup = $this->scenario();
        $session = $this->start($setup);
        $this->board($setup['passenger'], $session, '2026-11-23T06:20:00+07:00');
        $this->actingAs($setup['it'])->postJson('/api/v1/attendance/sessions/'.$session->id.'/revisions', [
            'lock_version' => $session->fresh()->lock_version, 'recognized_start_at' => '2026-11-23T05:30:00+07:00',
        ])->assertOk();
        $this->selectReturn($setup, $session, $setup['passenger'], 'AST');
        $this->dropOff($setup['passenger'], $session, '2026-11-23T19:00:00+07:00');
        $this->actingAs($setup['it'])->getJson('/api/v1/attendance/sessions/'.$session->id)->assertOk()
            ->assertJsonPath('data.calculated.start_at', '2026-11-22T22:50:00.000000Z')
            ->assertJsonPath('data.recognized.start_at', '2026-11-22T22:30:00.000000Z');
        $this->postJson('/api/v1/attendance/sessions/'.$session->id.'/reviews', ['lock_version' => $session->fresh()->lock_version, 'action' => 'verified'])->assertOk()->assertJsonPath('data.review_status', 'verified');
        $this->postJson('/api/v1/attendance/sessions/'.$session->id.'/revisions', ['lock_version' => $session->fresh()->lock_version, 'recognized_end_at' => '2026-11-23T19:30:00+07:00', 'reason' => 'Koreksi'])->assertConflict();
        $this->postJson('/api/v1/attendance/sessions/'.$session->id.'/reviews', ['lock_version' => $session->fresh()->lock_version, 'action' => 'reopened'])->assertOk()->assertJsonPath('data.review_status', 'needs_review');
        $this->assertDatabaseCount('attendance_reviews', 2);
        $this->assertDatabaseCount('attendance_revisions', 1);
    }

    public function test_missing_dropoff_can_receive_recognized_end_without_fabricating_user_evidence(): void
    {
        $setup = $this->scenario('MESS');
        $session = $this->start($setup);
        $this->board($setup['passenger'], $session, '2026-11-23T06:00:00+07:00');
        $this->selectReturn($setup, $session, $setup['passenger'], 'MESS');
        $this->travelTo(CarbonImmutable::parse('2026-11-23T20:00:00+07:00'));
        $this->actingAs($setup['it'])->postJson('/api/v1/attendance/sessions/'.$session->id.'/revisions', [
            'lock_version' => $session->fresh()->lock_version, 'recognized_end_at' => '2026-11-23T19:00:00+07:00', 'reason' => 'User lupa turun',
        ])->assertOk()->assertJsonPath('data.calculated.end_at', null)
            ->assertJsonPath('data.recognized.end_at', '2026-11-23T12:00:00.000000Z')
            ->assertJsonPath('data.missing_confirmations.return', true)->assertJsonPath('data.recognized.duration_minutes', 780);
        $this->assertDatabaseCount('service_confirmations', 1);
    }

    public function test_overnight_session_retains_original_service_date_and_exact_seconds_without_rounding(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-30T05:00:00+07:00'));
        $setup = $this->scenario('MESS');
        $session = $this->start($setup);
        $this->board($setup['passenger'], $session, '2026-11-30T06:00:00.123456+07:00');
        $this->selectReturn($setup, $session, $setup['passenger'], 'MESS');
        $this->travelTo(CarbonImmutable::parse('2026-12-01T01:00:00+07:00'));
        $this->actingAs($setup['driver']->user)->postJson('/api/v1/attendance/sessions', $this->selection($setup))->assertOk()->assertJsonPath('data.id', (string) $session->id);
        $this->dropOff($setup['passenger'], $session, '2026-12-01T03:00:01.623456+07:00');

        $this->actingAs($setup['driver']->user)->getJson('/api/v1/attendance/sessions/'.$session->id)->assertOk()
            ->assertJsonPath('data.service_date', '2026-11-30')->assertJsonPath('data.calculated.duration_seconds', 75601.5)
            ->assertJsonPath('data.calculated.duration_minutes', null)->assertJsonPath('data.calculated.start_at', '2026-11-29T23:00:00.123456Z');
        $this->assertDatabaseCount('work_sessions', 1);
    }

    public function test_missing_ast_standard_is_not_zero_and_zero_standard_is_accepted(): void
    {
        $setup = $this->scenario('AST', null);
        $session = $this->start($setup);
        $this->board($setup['passenger'], $session, '2026-11-23T06:00:00+07:00');
        $this->actingAs($setup['driver']->user)->getJson('/api/v1/attendance/sessions/'.$session->id)->assertOk()
            ->assertJsonPath('data.calculated.start_at', null)->assertJsonPath('data.return_available', true)->assertJsonPath('data.review_status', 'needs_review');
        $second = $this->scenario('AST', 0);
        $otherSession = $this->start($second);
        $this->board($second['passenger'], $otherSession, '2026-11-23T06:10:00+07:00');
        $this->actingAs($second['driver']->user)->getJson('/api/v1/attendance/sessions/'.$otherSession->id)->assertOk()
            ->assertJsonPath('data.calculated.start_at', '2026-11-22T23:10:00.000000Z');
    }

    public function test_invalid_client_timestamps_actor_claims_blank_notes_and_fake_gps_are_rejected(): void
    {
        $setup = $this->scenario();
        $this->actingAs($setup['driver']->user)->postJson('/api/v1/attendance/sessions', [...$this->selection($setup), 'service_date' => '2025-01-01'])->assertUnprocessable()->assertJsonValidationErrors('service_date');
        $session = $this->start($setup);
        $this->postJson('/api/v1/attendance/sessions/'.$session->id.'/notes', ['lock_version' => $session->lock_version, 'phase' => 'departure', 'body' => '   '])->assertUnprocessable()->assertJsonValidationErrors('body');
        $url = '/api/v1/attendance/services/'.$this->service($session, 'departure')->id.'/confirm';
        $this->actingAs($setup['passenger']->user)->postJson($url, ['lock_version' => $session->fresh()->lock_version, 'idempotency_key' => (string) Str::uuid(), 'confirmed_at' => '2020-01-01T00:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors('confirmed_at');
        $this->postJson($url, ['lock_version' => $session->fresh()->lock_version, 'idempotency_key' => (string) Str::uuid(), 'confirmed_by_user_id' => $setup['it']->id])->assertUnprocessable()->assertJsonValidationErrors('confirmed_by_user_id');
        $this->postJson($url, ['lock_version' => $session->fresh()->lock_version, 'idempotency_key' => (string) Str::uuid(), 'location' => ['status' => 'unavailable', 'latitude' => -7]])->assertUnprocessable()->assertJsonValidationErrors('location.latitude');
        $this->postJson($url, ['lock_version' => $session->fresh()->lock_version, 'idempotency_key' => (string) Str::uuid(), 'location' => ['status' => 'available', 'latitude' => -7, 'longitude' => 110, 'captured_at' => '2026-11-23 05:00:00']])->assertUnprocessable()->assertJsonValidationErrors('location.captured_at');
        $this->assertDatabaseCount('service_confirmations', 0);
    }

    public function test_inactive_accounts_and_choices_and_wrong_group_cannot_write(): void
    {
        $setup = $this->scenario();
        $setup['passenger']->user->forceFill(['is_active' => false])->save();
        $this->actingAs($setup['driver']->user)->postJson('/api/v1/attendance/sessions', $this->selection($setup))->assertUnprocessable()->assertJsonValidationErrors('passenger_id');
        $this->assertDatabaseCount('work_sessions', 0);
        $setup['passenger']->user->forceFill(['is_active' => true])->save();
        $this->postJson('/api/v1/attendance/sessions', [...$this->selection($setup), 'origin_type' => 'MESS'])->assertUnprocessable()->assertJsonValidationErrors('passenger_id');
        $session = $this->start($setup);
        $setup['passenger']->user->forceFill(['is_active' => false])->save();
        $this->actingAs($setup['passenger']->user)->postJson('/api/v1/attendance/services/'.$this->service($session, 'departure')->id.'/confirm', ['lock_version' => $session->fresh()->lock_version, 'idempotency_key' => (string) Str::uuid()])->assertUnauthorized();
        $this->assertDatabaseCount('service_confirmations', 0);
    }

    public function test_audit_failure_rolls_back_confirmation_and_calculation_together(): void
    {
        $setup = $this->scenario();
        $session = $this->start($setup);
        $service = $this->service($session, 'departure');
        $event = 'eloquent.creating: '.AuditLog::class;
        Event::listen($event, function (): never {
            throw new \RuntimeException('Audit write failed');
        });
        try {
            $this->actingAs($setup['passenger']->user)->postJson('/api/v1/attendance/services/'.$service->id.'/confirm', ['lock_version' => $session->fresh()->lock_version, 'idempotency_key' => (string) Str::uuid()])->assertStatus(500);
            $this->assertDatabaseCount('service_confirmations', 0);
            $this->assertSame($session->lock_version, $session->fresh()->lock_version);
            $this->assertNull($session->fresh()->calculated_start_at);
        } finally {
            Event::forget($event);
        }
    }

    public function test_attendance_mutations_require_authentication_and_csrf(): void
    {
        $this->getJson('/api/v1/attendance/sessions')->assertUnauthorized();
        $this->getJson('/api/v1/attendance/services')->assertUnauthorized();
        $setup = $this->scenario();
        $this->app->bind(PreventRequestForgery::class, fn ($app) => new class($app, $app['encrypter']) extends PreventRequestForgery
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
        $this->actingAs($setup['driver']->user)->postJson('/api/v1/attendance/sessions', $this->selection($setup))->assertStatus(419);
        $this->assertDatabaseCount('work_sessions', 0);
        $this->withSession(['_token' => 'attendance-token'])->withHeader('X-CSRF-TOKEN', 'attendance-token')
            ->postJson('/api/v1/attendance/sessions', $this->selection($setup))->assertCreated();
    }

    public function test_stale_confirmation_cannot_accept_a_changed_return_destination(): void
    {
        $setup = $this->scenario();
        $session = $this->start($setup);
        $this->board($setup['passenger'], $session, '2026-11-23T06:00:00+07:00');
        $this->selectReturn($setup, $session, $setup['passenger'], 'MESS');
        $service = $this->service($session, 'return');
        $version = $this->actingAs($setup['passenger']->user)->getJson('/api/v1/attendance/services')
            ->assertOk()->json('data.0.lock_version');
        $this->selectReturn($setup, $session, $setup['passenger'], 'AST');
        $this->travelTo(CarbonImmutable::parse('2026-11-23T19:00:00+07:00'));
        $payload = ['lock_version' => $version, 'idempotency_key' => (string) Str::uuid()];
        $url = '/api/v1/attendance/services/'.$service->id.'/confirm';
        $this->actingAs($setup['passenger']->user)->postJson($url, $payload)->assertConflict();
        $this->assertDatabaseCount('service_confirmations', 1);
        $this->postJson($url, [...$payload, 'lock_version' => $session->fresh()->lock_version])
            ->assertCreated()->assertJsonPath('data.destination_type', 'AST');
        $this->postJson($url, $payload)->assertOk();
        $this->assertDatabaseCount('service_confirmations', 2);
    }

    public function test_confirmation_replay_preserves_actual_gps_and_rejects_conflicting_payload(): void
    {
        $setup = $this->scenario('MESS');
        $session = $this->start($setup);
        $service = $this->service($session, 'departure');
        $this->travelTo(CarbonImmutable::parse('2026-11-23T06:00:00+07:00'));
        $location = ['status' => 'available', 'latitude' => 0, 'longitude' => 0,
            'accuracy_meters' => 0, 'captured_at' => '2026-11-23T05:59:59.123456+07:00'];
        $payload = ['lock_version' => $session->lock_version, 'idempotency_key' => (string) Str::uuid(),
            'location' => $location];
        $url = '/api/v1/attendance/services/'.$service->id.'/confirm';
        $this->actingAs($setup['passenger']->user)->postJson($url, $payload)->assertCreated()
            ->assertJsonPath('data.confirmation.location.latitude', '0.0000000');
        $this->postJson($url, [...$payload, 'location' => [...$location,
            'captured_at' => '2026-11-22T22:59:59.123456Z']])->assertOk();
        $this->postJson($url, [...$payload, 'location' => [...$location, 'latitude' => -7]])->assertConflict();
        $this->assertDatabaseCount('service_confirmations', 1);
        $this->assertDatabaseHas('service_confirmations', ['latitude' => 0, 'longitude' => 0]);
    }

    public function test_overlapping_effective_standards_reject_selection_and_rollback_the_session(): void
    {
        $setup = $this->scenario();
        ServiceStandard::factory()->create(['passenger_id' => $setup['passenger']->id,
            'origin_type' => 'AST', 'version' => 2]);
        $this->actingAs($setup['driver']->user)->postJson('/api/v1/attendance/sessions', $this->selection($setup))
            ->assertUnprocessable()->assertJsonValidationErrors('passenger_id');
        $this->assertDatabaseCount('work_sessions', 0);
        $this->assertDatabaseCount('work_session_services', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_end_correction_cannot_bypass_the_return_phase_and_ordinary_start_correction_is_not_authorization(): void
    {
        $setup = $this->scenario();
        $session = $this->start($setup);
        $this->travelTo(CarbonImmutable::parse('2026-11-23T20:00:00+07:00'));
        $url = '/api/v1/attendance/sessions/'.$session->id.'/revisions';
        $this->actingAs($setup['it'])->postJson($url, [
            'lock_version' => $session->lock_version, 'recognized_start_at' => '2026-11-23T05:30:00+07:00',
            'recognized_end_at' => '2026-11-23T19:00:00+07:00', 'reason' => 'Periksa layanan',
        ])->assertUnprocessable();
        $this->assertDatabaseCount('attendance_revisions', 0);
        $this->postJson($url, ['lock_version' => $session->lock_version,
            'recognized_start_at' => '2026-11-23T05:30:00+07:00', 'reason' => 'Koreksi tanpa pengesahan'])
            ->assertOk()->assertJsonPath('data.return_available', false);
        $this->actingAs($setup['driver']->user)->putJson('/api/v1/attendance/sessions/'.$session->id.'/services/return', [
            'lock_version' => $session->fresh()->lock_version, 'passenger_id' => $setup['passenger']->id,
            'vehicle_id' => $setup['driver']->default_vehicle_id, 'destination_type' => 'AST',
        ])->assertConflict();
        $this->assertNull($session->fresh()->recognized_end_at);
    }

    public function test_notes_and_review_changes_have_session_audit_and_completed_user_actions_are_disabled(): void
    {
        $setup = $this->scenario('MESS');
        $session = $this->start($setup);
        $this->board($setup['passenger'], $session, '2026-11-23T06:00:00+07:00');
        $this->selectReturn($setup, $session, $setup['passenger'], 'MESS');
        $this->actingAs($setup['driver']->user)->postJson('/api/v1/attendance/sessions/'.$session->id.'/notes', [
            'lock_version' => $session->fresh()->lock_version, 'phase' => 'return', 'body' => 'User lupa konfirmasi',
        ])->assertOk();
        $this->assertDatabaseHas('audit_logs', ['subject_id' => $session->id,
            'subject_type' => WorkSession::class, 'action' => 'attendance.session.noted']);
        $this->travelTo(CarbonImmutable::parse('2026-11-23T20:00:00+07:00'));
        $this->actingAs($setup['it'])->postJson('/api/v1/attendance/sessions/'.$session->id.'/revisions', [
            'lock_version' => $session->fresh()->lock_version, 'recognized_end_at' => '2026-11-23T19:00:00+07:00',
            'reason' => 'Bukti diperiksa',
        ])->assertOk();
        $this->postJson('/api/v1/attendance/sessions/'.$session->id.'/reviews', [
            'lock_version' => $session->fresh()->lock_version, 'action' => 'verified', 'reason' => 'Sesuai kronologi',
        ])->assertOk();
        $this->assertDatabaseHas('audit_logs', ['subject_id' => $session->id,
            'subject_type' => WorkSession::class, 'action' => 'attendance.session.reviewed']);
        $this->actingAs($setup['passenger']->user)->getJson('/api/v1/attendance/services')
            ->assertOk()->assertJsonPath('data.0.phase', 'return')->assertJsonPath('data.0.can_confirm', false);
        $this->postJson('/api/v1/attendance/services/'.$this->service($session, 'return')->id.'/confirm', [
            'lock_version' => $session->fresh()->lock_version, 'idempotency_key' => (string) Str::uuid(),
        ])->assertConflict();
        $this->assertDatabaseCount('service_confirmations', 1);
    }

    public function test_negative_recognized_duration_rolls_back_correction_and_audit(): void
    {
        $setup = $this->scenario('MESS');
        $session = $this->start($setup);
        $this->board($setup['passenger'], $session, '2026-11-23T06:00:00+07:00');
        $this->selectReturn($setup, $session, $setup['passenger'], 'MESS');
        $auditCount = AuditLog::count();
        $this->travelTo(CarbonImmutable::parse('2026-11-23T20:00:00+07:00'));
        $this->actingAs($setup['it'])->postJson('/api/v1/attendance/sessions/'.$session->id.'/revisions', [
            'lock_version' => $session->fresh()->lock_version, 'recognized_end_at' => '2026-11-23T05:00:00+07:00',
            'reason' => 'Waktu keliru',
        ])->assertUnprocessable()->assertJsonValidationErrors('recognized_end_at');
        $this->assertDatabaseCount('attendance_revisions', 0);
        $this->assertDatabaseCount('audit_logs', $auditCount);
        $this->assertNull($session->fresh()->recognized_end_at);
    }

    /** @return array{driver: Driver, passenger: Passenger, standard: ServiceStandard, it: User} */
    private function scenario(string $origin = 'AST', ?int $outbound = 30): array
    {
        $it = User::factory()->it()->create();
        $passenger = Passenger::factory()->create(['default_origin_type' => $origin]);
        $standard = ServiceStandard::factory()->create(['passenger_id' => $passenger->id, 'origin_type' => $origin, 'outbound_minutes' => $outbound, 'return_minutes' => 45]);
        $driver = Driver::factory()->create(['default_origin_type' => $origin, 'default_passenger_id' => $passenger->id]);

        return compact('driver', 'passenger', 'standard', 'it');
    }

    /** @param array{driver: Driver, passenger: Passenger} $setup
     * @return array<string, mixed> */
    private function selection(array $setup): array
    {
        return ['passenger_id' => $setup['passenger']->id, 'vehicle_id' => $setup['driver']->default_vehicle_id, 'origin_type' => $setup['driver']->default_origin_type];
    }

    /** @param array{driver: Driver, passenger: Passenger} $setup */
    private function start(array $setup): WorkSession
    {
        $response = $this->actingAs($setup['driver']->user)->postJson('/api/v1/attendance/sessions', $this->selection($setup))->assertCreated();

        return WorkSession::findOrFail($response->json('data.id'));
    }

    private function service(WorkSession $session, string $phase): WorkSessionService
    {
        return WorkSessionService::where('work_session_id', $session->id)->where('phase', $phase)->sole();
    }

    private function board(Passenger $passenger, WorkSession $session, string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time));
        $this->actingAs($passenger->user)->postJson('/api/v1/attendance/services/'.$this->service($session, 'departure')->id.'/confirm', ['lock_version' => $session->fresh()->lock_version, 'idempotency_key' => (string) Str::uuid()])->assertCreated();
    }

    /** @param array{driver: Driver} $setup */
    private function selectReturn(array $setup, WorkSession $session, Passenger $passenger, string $destination): void
    {
        $this->actingAs($setup['driver']->user)->putJson('/api/v1/attendance/sessions/'.$session->id.'/services/return', [
            'lock_version' => $session->fresh()->lock_version, 'passenger_id' => $passenger->id,
            'vehicle_id' => $setup['driver']->default_vehicle_id, 'destination_type' => $destination,
        ])->assertOk();
    }

    private function dropOff(Passenger $passenger, WorkSession $session, string $time): void
    {
        $this->travelTo(CarbonImmutable::parse($time));
        $this->actingAs($passenger->user)->postJson('/api/v1/attendance/services/'.$this->service($session, 'return')->id.'/confirm', ['lock_version' => $session->fresh()->lock_version, 'idempotency_key' => (string) Str::uuid()])->assertCreated();
    }
}
