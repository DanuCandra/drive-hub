<?php

namespace Tests\Feature;

use App\Models\ServiceConfirmation;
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

    public function test_preserves_offline_recording_time_separately_from_server_receipt(): void
    {
        $clientTime = CarbonImmutable::parse('2026-11-22T05:55:00.123456+07:00')->utc();
        $receiptTime = CarbonImmutable::parse('2026-11-22T06:10:00.123456+07:00')->utc();

        $event = SyncEvent::factory()->offline()->create([
            'client_recorded_at' => '2026-11-22T05:55:00.123456+07:00',
            'received_at' => '2026-11-22T06:10:00.123456+07:00',
        ])->fresh();

        $this->assertSame($clientTime->format('Y-m-d H:i:s.u'), $event->client_recorded_at->format('Y-m-d H:i:s.u'));
        $this->assertSame($receiptTime->format('Y-m-d H:i:s.u'), $event->received_at->format('Y-m-d H:i:s.u'));
        $this->assertInstanceOf(CarbonImmutable::class, $event->client_recorded_at);
        $this->assertInstanceOf(CarbonImmutable::class, $event->received_at);
        $this->assertTrue($event->recorded_offline);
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

    public function test_receiving_transport_data_does_not_create_confirmation_or_calculated_work_time(): void
    {
        $session = WorkSession::factory()->create([
            'calculated_start_at' => null,
            'calculated_end_at' => null,
            'calculated_duration_minutes' => null,
            'recognized_start_at' => null,
            'recognized_end_at' => null,
        ]);
        $event = SyncEvent::factory()->offline()->for($session, 'workSession')->create();

        $this->assertTrue($event->workSession->is($session));
        $this->assertNull($event->confirmation);
        $this->assertDatabaseCount('service_confirmations', 0);
        $this->assertNull($session->fresh()->calculated_start_at);
        $this->assertNull($session->fresh()->calculated_end_at);
        $this->assertNull($session->fresh()->calculated_duration_minutes);
        $this->assertNull($session->fresh()->recognized_start_at);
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
            'client_session_id' => $child->client_session_id,
        ]);

        $this->assertSame($parent->client_event_id, $child->fresh()->depends_on_event_id);
        $this->assertDatabaseCount('sync_events', 2);
    }

    public function test_allows_existing_online_confirmations_without_a_sync_receipt(): void
    {
        $confirmations = ServiceConfirmation::factory()->count(2)->create(['sync_event_id' => null]);

        $this->assertCount(2, $confirmations);
        $this->assertNull($confirmations[0]->fresh()->sync_event_id);
        $this->assertNull($confirmations[1]->fresh()->sync_event_id);
    }

    public function test_one_sync_receipt_cannot_back_two_distinct_confirmations(): void
    {
        $event = SyncEvent::factory()->create();
        $confirmation = ServiceConfirmation::factory()->create(['sync_event_id' => $event->id]);

        $this->assertTrue($event->fresh()->confirmation->is($confirmation));
        $this->assertTrue($confirmation->syncEvent->is($event));

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('service_confirmations.sync_event_id');

        ServiceConfirmation::factory()->create(['sync_event_id' => $event->id]);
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
