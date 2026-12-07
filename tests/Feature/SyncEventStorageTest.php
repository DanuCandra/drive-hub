<?php

namespace Tests\Feature;

use App\Models\SyncEvent;
use App\Models\User;
use App\Models\WorkSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SyncEventStorageTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('testing', $this->app->environment());
        $this->assertSame('sqlite', config('database.default'), 'Storage tests must never use the operational SQL Server connection.');
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
    }

    public function test_preserves_client_recording_time_separately_from_server_receipt(): void
    {
        $clientTime = CarbonImmutable::parse('2026-11-22T05:55:00.123456+07:00')->utc();
        $receiptTime = CarbonImmutable::parse('2026-11-22T06:10:00.123456+07:00')->utc();

        $event = SyncEvent::factory()->create([
            'client_recorded_at' => '2026-11-22T05:55:00.123456+07:00',
            'received_at' => '2026-11-22T06:10:00.123456+07:00',
        ])->fresh();

        $this->assertSame($clientTime->format('Y-m-d H:i:s.u'), $event->client_recorded_at->format('Y-m-d H:i:s.u'));
        $this->assertSame($receiptTime->format('Y-m-d H:i:s.u'), $event->received_at->format('Y-m-d H:i:s.u'));
        $this->assertInstanceOf(CarbonImmutable::class, $event->client_recorded_at);
        $this->assertInstanceOf(CarbonImmutable::class, $event->received_at);
        $this->assertSame('received', $event->status);
        $this->assertNull($event->processed_at);
        $this->assertSame(['location' => ['status' => 'unavailable']], $event->payload);
    }

    #[DataProvider('baseVersions')]
    public function test_preserves_unknown_initial_and_later_client_observed_versions(?int $baseVersion): void
    {
        $event = SyncEvent::factory()->create(['base_version' => $baseVersion])->fresh();

        $this->assertSame($baseVersion, $event->base_version);
    }

    /** @return array<string, array{?int}> */
    public static function baseVersions(): array
    {
        return [
            'unknown version' => [null],
            'initial version' => [0],
            'later version' => [7],
        ];
    }

    #[DataProvider('duplicatePayloads')]
    public function test_does_not_store_a_second_receipt_with_the_same_client_event_id(array $payload): void
    {
        $event = SyncEvent::factory()->create();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('sync_events.client_event_id');

        SyncEvent::factory()->for($event->actor, 'actor')->create([
            'client_event_id' => $event->client_event_id,
            'payload' => $payload,
        ]);
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function duplicatePayloads(): array
    {
        return [
            'same payload retry' => [['location' => ['status' => 'unavailable']]],
            'conflicting payload retry' => [['location' => ['status' => 'permission_denied']]],
        ];
    }

    public function test_a_stored_receipt_does_not_create_attendance_or_change_recognized_time(): void
    {
        $session = WorkSession::factory()->create([
            'recognized_start_at' => '2026-11-22T00:00:00Z',
            'recognized_end_at' => null,
        ]);
        $event = SyncEvent::factory()->for($session, 'workSession')->create();

        $this->assertTrue($event->workSession->is($session));
        $this->assertDatabaseCount('attendance_events', 0);
        $this->assertSame('2026-11-22T00:00:00.000000Z', $session->fresh()->recognized_start_at->toISOString());
        $this->assertNull($session->fresh()->recognized_end_at);
    }

    public function test_stores_child_receipt_before_its_parent_dependency_arrives(): void
    {
        $parentId = '6fb63331-118c-4cce-9522-76e62c17494a';
        $child = SyncEvent::factory()->create(['depends_on_event_id' => $parentId]);

        $this->assertSame($parentId, $child->fresh()->depends_on_event_id);
        $this->assertDatabaseMissing('sync_events', ['client_event_id' => $parentId]);

        $parent = SyncEvent::factory()->for($child->actor, 'actor')->create([
            'client_event_id' => $parentId,
        ]);

        $this->assertSame($parent->client_event_id, $child->fresh()->depends_on_event_id);
        $this->assertDatabaseCount('sync_events', 2);
    }

    public function test_client_fill_cannot_claim_server_actor_processing_or_receipt_fields(): void
    {
        $actor = User::factory()->state(['role' => 'user'])->create();
        $event = new SyncEvent;
        $event->actor_user_id = $actor->id;
        $event->status = 'received';

        $event->fill([
            'actor_user_id' => $actor->id + 1,
            'status' => 'applied',
            'received_at' => '2026-11-22T05:00:00Z',
            'processed_at' => '2026-11-22T05:00:00Z',
            'work_session_id' => 123,
            'payload_hash' => str_repeat('0', 64),
            'rejection_code' => 'forged',
        ]);

        $this->assertSame($actor->id, $event->actor_user_id);
        $this->assertSame('received', $event->status);
        $this->assertNull($event->received_at);
        $this->assertNull($event->processed_at);
        $this->assertNull($event->work_session_id);
        $this->assertNull($event->payload_hash);
        $this->assertNull($event->rejection_code);
    }

    public function test_implicit_serialization_does_not_expose_internal_payload_or_hash(): void
    {
        $event = SyncEvent::factory()->make();

        $this->assertArrayNotHasKey('payload', $event->toArray());
        $this->assertArrayNotHasKey('payload_hash', $event->toArray());
        $this->assertNotEmpty($event->payload);
        $this->assertNotEmpty($event->payload_hash);
    }
}
