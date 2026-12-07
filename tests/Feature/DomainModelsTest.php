<?php

namespace Tests\Feature;

use App\Models\AttendanceRevision;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Passenger;
use App\Models\RecordedModel;
use App\Models\User;
use App\Models\WorkSession;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Hash;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DomainModelsTest extends TestCase
{
    use LazilyRefreshDatabase;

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

    public function test_multiple_users_can_share_the_same_default_driver(): void
    {
        $driver = Driver::factory()->create();
        $passengers = Passenger::factory()->count(2)->for($driver, 'defaultDriver')->create();

        $this->assertTrue($passengers->first()->defaultDriver->is($driver));
        $this->assertCount(2, $driver->defaultForPassengers);
        $this->assertSame('user', $passengers->first()->user->role);
        $this->assertSame('driver', $driver->user->role);
    }

    public function test_offset_timestamps_are_normalized_without_changing_the_service_date(): void
    {
        $session = WorkSession::factory()->create([
            'service_date' => '2026-11-22',
            'recognized_start_at' => '2026-11-22T05:25:45.123456+07:00',
        ])->fresh();

        $this->assertInstanceOf(CarbonImmutable::class, $session->recognized_start_at);
        $this->assertSame('2026-11-21T22:25:45.123456Z', $session->recognized_start_at->toISOString());
        $this->assertSame('2026-11-21 22:25:45.123456', $session->getRawOriginal('recognized_start_at'));
        $this->assertSame('2026-11-22', $session->service_date->toDateString());
        $this->assertNull($session->recognized_duration_minutes);
    }

    public function test_audit_resolves_its_subject_and_preserves_json_values(): void
    {
        $session = WorkSession::factory()->create();
        $audit = AuditLog::factory()->for($session, 'subject')->create([
            'before_values' => ['recognized' => ['end_at' => null]],
            'after_values' => ['recognized' => ['end_at' => '2026-11-22T10:00:00Z']],
        ])->fresh();

        $this->assertTrue($audit->subject->is($session));
        $this->assertSame(['recognized' => ['end_at' => null]], $audit->before_values);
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
            'revision' => [AttendanceRevision::class, 'reason'],
            'audit' => [AuditLog::class, 'action'],
        ];
    }
}
