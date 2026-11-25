<?php

namespace Tests\Feature;

use App\Http\Requests\Api\V1\SyncBatchRequest;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Validator as LaravelValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SyncBatchContractTest extends TestCase
{
    public function test_valid_offline_confirmation_preserves_client_time_without_creating_official_attendance(): void
    {
        $validator = $this->validator($this->payload());
        $this->assertTrue($validator->passes(), $validator->errors()->toJson());
        $validated = $validator->validated();
        $this->assertSame('2026-11-22T05:55:00.123456+07:00', $validated['events'][0]['client_recorded_at']);
        $this->assertArrayNotHasKey('confirmed_at', $validated['events'][0]);
        $this->assertArrayNotHasKey('actor_user_id', $validated);
    }

    #[DataProvider('invalidFields')]
    public function test_rejects_malformed_or_server_owned_fields(string $path, mixed $value, string $errorKey): void
    {
        $payload = $this->payload();
        Arr::set($payload, $path, $value);
        $validator = $this->validator($payload);
        $this->assertFalse($validator->passes());
        $this->assertArrayHasKey($errorKey, $validator->errors()->toArray());
    }

    /** @return array<string, array{string, mixed, string}> */
    public static function invalidFields(): array
    {
        return [
            'protocol' => ['protocol_version', 2, 'protocol_version'],
            'missing device' => ['device_id', null, 'device_id'],
            'device uuid' => ['device_id', 'phone-a', 'device_id'],
            'scalar event' => ['events.0', 'wrong', 'events.0'],
            'event uuid' => ['events.0.client_event_id', 'event-a', 'events.0.client_event_id'],
            'session uuid' => ['events.0.client_session_id', 'session-a', 'events.0.client_session_id'],
            'unknown action' => ['events.0.event_type', 'service.driver_self_confirmed', 'events.0.event_type'],
            'no timezone' => ['events.0.client_recorded_at', '2026-11-22T05:55:00', 'events.0.client_recorded_at'],
            'invalid date' => ['events.0.client_recorded_at', '2026-02-30T05:55:00Z', 'events.0.client_recorded_at'],
            'invalid hour' => ['events.0.client_recorded_at', '2026-11-22T24:00:00Z', 'events.0.client_recorded_at'],
            'invalid second' => ['events.0.client_recorded_at', '2026-11-22T23:59:60Z', 'events.0.client_recorded_at'],
            'invalid offset' => ['events.0.client_recorded_at', '2026-11-22T23:59:59+07:60', 'events.0.client_recorded_at'],
            'strict boolean' => ['events.0.recorded_offline', 'true', 'events.0.recorded_offline'],
            'negative version' => ['events.0.base_version', -1, 'events.0.base_version'],
            'fractional version' => ['events.0.base_version', 0.5, 'events.0.base_version'],
            'dependency uuid' => ['events.0.depends_on_event_id', 'event-b', 'events.0.depends_on_event_id'],
            'empty payload' => ['events.0.payload', [], 'events.0.payload'],
            'service reference' => ['events.0.payload.work_session_service_id', null, 'events.0.payload.work_session_service_id'],
            'gps status' => ['events.0.payload.location.status', 'fake', 'events.0.payload.location.status'],
            'latitude range' => ['events.0.payload.location.latitude', 91, 'events.0.payload.location.latitude'],
            'negative accuracy' => ['events.0.payload.location.accuracy_meters', -1, 'events.0.payload.location.accuracy_meters'],
            'accuracy overflow' => ['events.0.payload.location.accuracy_meters', 1e100, 'events.0.payload.location.accuracy_meters'],
            'gps clock' => ['events.0.payload.location.captured_at', '2026-11-22T24:00:00Z', 'events.0.payload.location.captured_at'],
            'root actor spoofing' => ['actor_user_id', 100, 'actor_user_id'],
            'event actor spoofing' => ['events.0.actor_user_id', 100, 'events.0'],
            'official time spoofing' => ['events.0.confirmed_at', '2026-11-22T05:30:00Z', 'events.0'],
            'recognized time spoofing' => ['events.0.payload.recognized_start_at', '2026-11-22T05:30:00Z', 'events.0.payload'],
        ];
    }

    public function test_batch_is_a_nonempty_bounded_list_with_unique_event_ids_ignoring_case(): void
    {
        $payload = $this->payload();
        foreach ([[], ['key' => $payload['events'][0]], array_fill(0, 51, $payload['events'][0])] as $events) {
            $invalid = $payload;
            $invalid['events'] = $events;
            $validator = $this->validator($invalid);
            $this->assertFalse($validator->passes());
            $this->assertArrayHasKey('events', $validator->errors()->toArray());
        }
        $duplicate = $payload['events'][0];
        $duplicate['client_event_id'] = strtoupper($duplicate['client_event_id']);
        $payload['events'][] = $duplicate;
        $validator = $this->validator($payload);
        $this->assertFalse($validator->passes());
        $this->assertArrayHasKey('events.1.client_event_id', $validator->errors()->toArray());
    }

    public function test_dependency_may_arrive_later_but_cannot_form_a_cycle(): void
    {
        $payload = $this->payload();
        $firstId = $payload['events'][0]['client_event_id'];
        $secondId = '2d6bfc80-7001-4cc8-9c1e-b01234567890';
        $payload['events'][0]['depends_on_event_id'] = $secondId;
        $this->assertTrue($this->validator($payload)->passes());
        $second = $payload['events'][0];
        $second['client_event_id'] = $secondId;
        $second['depends_on_event_id'] = $firstId;
        $payload['events'][] = $second;
        $validator = $this->validator($payload);
        $this->assertFalse($validator->passes());
        $this->assertArrayHasKey('events.0.depends_on_event_id', $validator->errors()->toArray());

        $payload['events'] = [$payload['events'][0]];
        $payload['events'][0]['depends_on_event_id'] = strtoupper($firstId);
        $this->assertFalse($this->validator($payload)->passes());
    }

    public function test_driver_cannot_submit_user_confirmation(): void
    {
        $validator = $this->validator($this->payload(), 'driver');
        $this->assertFalse($validator->passes());
        $this->assertSame('Aksi ini tidak sesuai dengan peran akun.', $validator->errors()->first('events.0.event_type'));
    }

    public function test_available_gps_is_complete_and_unavailable_gps_does_not_include_coordinates(): void
    {
        $payload = $this->payload();
        $payload['events'][0]['payload']['location'] = ['status' => 'available'];
        $validator = $this->validator($payload);
        $this->assertFalse($validator->passes());
        $this->assertArrayHasKey('events.0.payload.location.latitude', $validator->errors()->toArray());
        $payload['events'][0]['payload']['location'] = [
            'status' => 'available', 'latitude' => -6.1, 'longitude' => 110.4,
            'accuracy_meters' => 15, 'captured_at' => '2026-11-22T05:55:00+07:00',
        ];
        $this->assertTrue($this->validator($payload)->passes());
        $payload['events'][0]['payload']['location']['status'] = 'permission_denied';
        $this->assertFalse($this->validator($payload)->passes());
    }

    #[DataProvider('driverEvents')]
    public function test_driver_operations_have_their_own_payload_and_role(string $type, array $fields): void
    {
        $payload = $this->payload();
        $payload['events'][0]['event_type'] = $type;
        $payload['events'][0]['payload'] = $fields;
        $validator = $this->validator($payload, 'driver');
        $this->assertTrue($validator->passes(), $validator->errors()->toJson());
        $this->assertFalse($this->validator($payload, 'user')->passes());
    }

    /** @return array<string, array{string, array<string, mixed>}> */
    public static function driverEvents(): array
    {
        return [
            'departure' => ['service.departure_selected', ['passenger_id' => '1', 'vehicle_id' => '2', 'origin_type' => 'MESS']],
            'return' => ['service.return_selected', ['passenger_id' => '3', 'vehicle_id' => '2', 'destination_type' => 'AST']],
            'note' => ['service.note_added', ['phase' => 'return', 'body' => 'Lalu lintas padat.']],
        ];
    }

    public function test_only_active_driver_or_user_accounts_may_submit_transport(): void
    {
        foreach (['driver' => true, 'user' => true, 'ga' => false, 'it' => false, 'unknown' => false] as $role => $allowed) {
            $request = new SyncBatchRequest;
            $request->setUserResolver(fn (): User => User::factory()->make(['role' => $role, 'is_active' => true]));
            $this->assertSame($allowed, $request->authorize());
        }
        $request = new SyncBatchRequest;
        $request->setUserResolver(fn (): User => User::factory()->make(['role' => 'user', 'is_active' => false]));
        $this->assertFalse($request->authorize());
        $request->setUserResolver(fn () => null);
        $this->assertFalse($request->authorize());
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'protocol_version' => 1,
            'device_id' => 'c11efc80-7001-4cc8-9c1e-a01234567890',
            'events' => [[
                'client_event_id' => '1d6bfc80-7001-4cc8-9c1e-a01234567890',
                'client_session_id' => 'a11efc80-7001-4cc8-9c1e-a01234567890',
                'event_type' => 'service.user_boarded',
                'client_recorded_at' => '2026-11-22T05:55:00.123456+07:00',
                'recorded_offline' => true,
                'payload' => ['work_session_service_id' => '1', 'location' => ['status' => 'unavailable']],
            ]],
        ];
    }

    /**
     * No ingestion endpoint exists yet; this checks transport, not business authorization.
     *
     * @param  array<string, mixed>  $payload
     */
    private function validator(array $payload, string $role = 'user'): LaravelValidator
    {
        $request = SyncBatchRequest::create('/api/v1/sync', 'POST', $payload);
        $request->setUserResolver(fn (): User => User::factory()->make(['role' => $role, 'is_active' => true]));
        $validator = Validator::make($request->all(), $request->rules());
        foreach ($request->after() as $callback) {
            $validator->after($callback);
        }

        return $validator;
    }
}
