<?php

namespace Tests\Feature;

use App\Models\AttendanceNote;
use App\Models\AttendanceReview;
use App\Models\AttendanceRevision;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Passenger;
use App\Models\RecordedModel;
use App\Models\ScheduleChangeRequest;
use App\Models\ServiceConfirmation;
use App\Models\ServiceStandard;
use App\Models\User;
use App\Models\WorkSession;
use App\Models\WorkSessionService;
use Carbon\CarbonImmutable;
use Database\Seeders\PresentationAccountSeeder;
use Database\Seeders\PresentationOperationalSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DomainModelsTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));
    }

    public function test_nik_remains_text_and_privileged_attributes_cannot_be_mass_assigned(): void
    {
        $user = User::factory()->driver()->create();
        $user->fill(['nik' => '00001234', 'role' => 'it', 'is_active' => false, 'password' => 'new-password'])->save();
        $user->refresh();

        $this->assertSame('00001234', $user->nik);
        $this->assertSame('driver', $user->role);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('new-password', $user->password));
        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('remember_token', $user->toArray());
    }

    public function test_default_driver_and_passenger_are_independent_nonexclusive_preferences(): void
    {
        $first = Driver::factory()->create();
        $second = Driver::factory()->mess()->create();
        $passenger = Passenger::factory()->mess()->for($second, 'defaultDriver')->create();
        $first->update(['default_passenger_id' => $passenger->getKey()]);
        $second->update(['default_passenger_id' => $passenger->getKey()]);

        $this->assertTrue($first->fresh()->defaultPassenger->is($passenger));
        $this->assertTrue($second->fresh()->defaultPassenger->is($passenger));
        $this->assertTrue($passenger->fresh()->defaultDriver->is($second));
        $this->assertCount(2, $passenger->fresh()->defaultForDrivers);
        $this->assertSame('user', $passenger->user->role);
        $this->assertSame('driver', $first->user->role);
    }

    public function test_phases_share_a_session_but_can_serve_different_passengers(): void
    {
        $session = WorkSession::factory()->create();
        $departure = WorkSessionService::factory()->for($session)->create();
        $return = WorkSessionService::factory()->for($session)->returning('MESS')->create();

        $this->assertCount(2, $session->fresh()->services);
        $this->assertSame($session->driver->user_id, $departure->selectedBy->getKey());
        $this->assertSame($session->driver->default_vehicle_id, $return->vehicle_id);
        $this->assertNotSame($departure->passenger_id, $return->passenger_id);
        $this->assertSame('AST', $departure->origin_type);
        $this->assertSame('MESS', $return->destination_type);
        $this->assertNull($return->origin_type);
        $this->assertArrayNotHasKey('origin_location_id', $departure->getAttributes());
        $this->assertArrayNotHasKey('destination_location_id', $return->getAttributes());
        $this->assertTrue($session->driver->user->driver->is($session->driver));
        $this->assertTrue($departure->passenger->user->passenger->is($departure->passenger));
    }

    public function test_selection_snapshots_survive_master_edits(): void
    {
        $service = WorkSessionService::factory()->create();
        $snapshot = $service->selection_snapshot;
        $outbound = $service->standard_outbound_minutes;
        $return = $service->standard_return_minutes;

        $service->serviceStandard->update(['outbound_minutes' => 90, 'return_minutes' => 120]);
        $service->passenger->user->update(['name' => 'Nama baru']);
        $service->vehicle->update(['plate_number' => 'H 9999 NEW']);
        $service->refresh();

        $this->assertSame($snapshot, $service->selection_snapshot);
        $this->assertSame($outbound, $service->standard_outbound_minutes);
        $this->assertSame($return, $service->standard_return_minutes);
        $this->assertSame(90, $service->serviceStandard->outbound_minutes);
    }

    public function test_null_is_preserved_instead_of_coerced_to_zero(): void
    {
        $session = WorkSession::factory()->create(['recognized_duration_minutes' => 0]);
        $standard = ServiceStandard::factory()->mess()->create();

        $this->assertNull($session->fresh()->calculated_duration_minutes);
        $this->assertSame(0, $session->fresh()->recognized_duration_minutes);
        $this->assertNull($standard->fresh()->outbound_minutes);
        $this->assertNull($standard->fresh()->return_minutes);
    }

    public function test_confirmation_has_the_phase_owner_and_retains_microsecond_timestamps(): void
    {
        $service = WorkSessionService::factory()->returning()->create();
        $instant = CarbonImmutable::parse('2026-11-22T12:30:45.123456Z');
        $event = ServiceConfirmation::factory()->for($service, 'service')->create([
            'confirmed_at' => $instant,
            'received_at' => $instant->addMinutes(15),
            'latitude' => '-6.1234567',
            'accuracy_meters' => '12.50',
        ])->fresh();

        $this->assertSame('DROPPED_OFF', $event->confirmation_type);
        $this->assertSame($service->passenger->user_id, $event->confirmed_by_user_id);
        $this->assertInstanceOf(CarbonImmutable::class, $event->confirmed_at);
        $this->assertSame('2026-11-22T12:30:45.123456Z', $event->confirmed_at->toISOString());
        $this->assertSame('2026-11-22T12:45:45.123456Z', $event->received_at->toISOString());
        $this->assertSame('-6.1234567', $event->latitude);
        $this->assertSame('12.50', $event->accuracy_meters);
        $this->assertArrayNotHasKey('updated_at', $event->toArray());
    }

    public function test_recognized_start_can_be_recorded_when_original_evidence_is_missing(): void
    {
        $revision = AttendanceRevision::factory()->create()->fresh();

        $this->assertNull($revision->before_start_at);
        $this->assertNull($revision->before_duration_minutes);
        $this->assertInstanceOf(CarbonImmutable::class, $revision->after_start_at);
        $this->assertNull($revision->after_end_at);
        $this->assertNull($revision->workSession->calculated_start_at);
        $this->assertSame('ga', $revision->revisedBy->role);
        $this->assertSame(['source' => 'driver_chronology'], $revision->evidence);
    }

    public function test_offset_timestamps_are_normalized_before_storage_without_shifting_local_service_dates(): void
    {
        $session = WorkSession::factory()->create([
            'service_date' => '2026-11-22',
            'calculated_start_at' => '2026-11-22T05:25:45.123456+07:00',
        ])->fresh();
        $service = WorkSessionService::factory()->for($session)->create();
        $confirmation = ServiceConfirmation::factory()->for($service, 'service')->create([
            'confirmed_at' => CarbonImmutable::parse('2026-11-22T05:55:45.123456+07:00'),
            'received_at' => '2026-11-22T06:10:45.654321+07:00',
        ])->fresh();

        $this->assertSame('2026-11-21T22:25:45.123456Z', $session->calculated_start_at->toISOString());
        $this->assertSame('2026-11-21 22:25:45.123456', $session->getRawOriginal('calculated_start_at'));
        $this->assertSame('2026-11-21T22:55:45.123456Z', $confirmation->confirmed_at->toISOString());
        $this->assertSame('2026-11-21T23:10:45.654321Z', $confirmation->received_at->toISOString());
        $this->assertSame('2026-11-22', $session->service_date->toDateString());
        $this->assertSame('2026-11-21T22:55:45.123456Z', $confirmation->toArray()['confirmed_at']);
    }

    public function test_schedule_request_references_its_passenger_and_jakarta_service_date(): void
    {
        $request = ScheduleChangeRequest::factory()->create()->fresh();

        $this->assertSame($request->passenger->user_id, $request->requestedBy->getKey());
        $this->assertSame($request->service_date->toDateString(), $request->reference_pickup_at->setTimezone('Asia/Jakarta')->toDateString());
        $this->assertSame('06:00', $request->reference_pickup_at->setTimezone('Asia/Jakarta')->format('H:i'));
        $this->assertSame('05:30', $request->requested_pickup_at->setTimezone('Asia/Jakarta')->format('H:i'));
        $this->assertSame('pending', $request->status);
        $this->assertNull($request->reviewedBy);
    }

    public function test_audit_resolves_its_subject_and_preserves_json_values(): void
    {
        $session = WorkSession::factory()->create();
        $audit = AuditLog::factory()->create([
            'subject_type' => WorkSession::class,
            'subject_id' => $session->getKey(),
            'before_values' => ['recognized_start_at' => null],
            'after_values' => ['recognized_start_at' => '2026-11-22T00:00:00Z'],
        ])->fresh();

        $this->assertTrue($audit->subject->is($session));
        $this->assertSame(['recognized_start_at' => null], $audit->before_values);
        $this->assertSame('ga', $audit->actor->role);
        $this->assertTrue($audit->actor->auditLogs->contains($audit));
    }

    /** @param class-string<RecordedModel> $modelClass */
    #[DataProvider('recordedModels')]
    public function test_original_evidence_cannot_be_updated(string $modelClass, string $column): void
    {
        $record = $modelClass::factory()->create();
        $record->setAttribute($column, 'Changed');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Recorded evidence cannot be updated');
        $record->save();
    }

    /** @param class-string<RecordedModel> $modelClass */
    #[DataProvider('recordedModels')]
    public function test_original_evidence_cannot_be_deleted(string $modelClass, string $column): void
    {
        $record = $modelClass::factory()->create();

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Recorded evidence cannot be deleted');
        $record->delete();
    }

    /** @return array<string, array{class-string<RecordedModel>, string}> */
    public static function recordedModels(): array
    {
        return [
            'confirmation' => [ServiceConfirmation::class, 'location_note'],
            'chronology' => [AttendanceNote::class, 'body'],
            'revision' => [AttendanceRevision::class, 'reason'],
            'review' => [AttendanceReview::class, 'reason'],
            'audit' => [AuditLog::class, 'reason'],
        ];
    }

    public function test_presentation_operational_seed_creates_linked_masters_without_attendance(): void
    {
        $this->seed([PresentationAccountSeeder::class, PresentationOperationalSeeder::class]);

        $driver = Driver::whereHas('user', fn ($query) => $query->where('nik', 'DRV001'))->sole();
        $this->assertTrue($driver->defaultPassenger->defaultDriver->is($driver));
        $this->assertCount(1, $driver->defaultPassenger->serviceStandards);
        $this->assertSame(0, WorkSession::count());
    }

    public function test_presentation_operational_seed_refuses_a_production_environment(): void
    {
        app()->detectEnvironment(fn (): string => 'production');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('local or testing');
        (new PresentationOperationalSeeder)->run();
    }
}
