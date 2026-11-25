<?php

namespace App\Http\Requests\Api\V1;

use App\Models\SyncEvent;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Transport validation for future authenticated ingestion; no sync endpoint is registered yet.
 * A valid envelope does not authorize a session, accept its time, or apply its business event.
 */
class SyncBatchRequest extends FormRequest
{
    private const string TimestampPattern = '/^\d{4}-\d{2}-\d{2}T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d{1,6})?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)$/D';

    public function authorize(): bool
    {
        $actor = $this->user();

        return $actor instanceof User && $actor->is_active && in_array($actor->role, ['driver', 'user'], true);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = [
            'protocol_version' => ['required', 'integer', Rule::in([1])],
            'device_id' => ['required', 'uuid'],
            'events' => ['required', 'array', 'list', 'min:1', 'max:50'],
            'events.*' => ['required', 'array:client_event_id,client_session_id,work_session_id,event_type,client_recorded_at,recorded_offline,depends_on_event_id,base_version,payload'],
            'events.*.client_event_id' => ['required', 'uuid', 'distinct:ignore_case'],
            'events.*.client_session_id' => ['required', 'uuid'],
            'events.*.work_session_id' => ['nullable', 'integer', 'min:1'],
            'events.*.event_type' => ['required', Rule::in(SyncEvent::EVENT_TYPES)],
            'events.*.client_recorded_at' => $this->timestampRules(),
            'events.*.recorded_offline' => ['required', 'boolean:strict'],
            'events.*.depends_on_event_id' => ['nullable', 'uuid'],
            'events.*.base_version' => ['nullable', 'integer', 'min:0', 'max:2147483647'],
            'events.*.payload' => ['required', 'array'],
        ];

        foreach ((array) $this->input('events', []) as $index => $event) {
            if (! is_int($index) || ! is_array($event)) {
                continue;
            }

            $fields = $this->payloadRules($event['event_type'] ?? null);
            if ($fields === []) {
                continue;
            }

            $prefix = "events.{$index}.payload";
            $keys = array_unique(array_map(fn (string $key): string => explode('.', $key)[0], array_keys($fields)));
            $rules[$prefix] = ['required', 'array:'.implode(',', $keys)];

            foreach ($fields as $field => $fieldRules) {
                $rules["{$prefix}.{$field}"] = $fieldRules;
            }
        }

        return $rules;
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach (array_diff(array_keys($this->all()), ['protocol_version', 'device_id', 'events']) as $key) {
                $validator->errors()->add($key, 'Field ini tidak termasuk kontrak sinkronisasi.');
            }

            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $events = $this->input('events');
            $byId = [];

            foreach ($events as $index => $event) {
                $byId[strtolower($event['client_event_id'])] = $event;
                $userEvent = in_array($event['event_type'], ['service.user_boarded', 'service.user_dropped_off'], true);
                $expectedRole = $userEvent ? 'user' : 'driver';

                if ($this->user()?->role !== $expectedRole) {
                    $validator->errors()->add("events.{$index}.event_type", 'Aksi ini tidak sesuai dengan peran akun.');
                }

                $location = $event['payload']['location'] ?? null;
                if (is_array($location)) {
                    foreach (['latitude', 'longitude', 'accuracy_meters', 'captured_at'] as $field) {
                        $value = $location[$field] ?? null;
                        if ($location['status'] === 'available' && $value === null) {
                            $validator->errors()->add("events.{$index}.payload.location.{$field}", 'Lengkapi data lokasi yang tersedia.');
                        } elseif ($location['status'] !== 'available' && $value !== null) {
                            $validator->errors()->add("events.{$index}.payload.location.{$field}", 'Lokasi yang tidak tersedia tidak boleh berisi koordinat atau waktu rekaan.');
                        }
                    }
                }
            }

            foreach ($events as $index => $event) {
                $seen = [strtolower($event['client_event_id']) => true];
                $dependency = $event['depends_on_event_id'] ?? null;
                while ($dependency !== null) {
                    $dependency = strtolower($dependency);
                    if (isset($seen[$dependency])) {
                        $validator->errors()->add("events.{$index}.depends_on_event_id", 'Urutan kejadian tidak boleh bergantung pada dirinya sendiri atau membentuk siklus.');
                        break;
                    }

                    $seen[$dependency] = true;
                    $dependency = $byId[$dependency]['depends_on_event_id'] ?? null;
                }
            }
        }];
    }

    /** @return array<string, mixed> */
    private function payloadRules(mixed $eventType): array
    {
        return match ($eventType) {
            'service.departure_selected' => [
                'passenger_id' => ['required', 'integer', 'min:1'],
                'vehicle_id' => ['required', 'integer', 'min:1'],
                'origin_type' => ['required', Rule::in(['AST', 'MESS'])],

            ],
            'service.return_selected' => [
                'passenger_id' => ['required', 'integer', 'min:1'],
                'vehicle_id' => ['required', 'integer', 'min:1'],
                'destination_type' => ['required', Rule::in(['AST', 'MESS'])],

            ],
            'service.note_added' => [
                'phase' => ['required', Rule::in(['departure', 'return'])],
                'body' => ['required', 'string', 'max:2000'],
            ],
            'service.user_boarded', 'service.user_dropped_off' => [
                'work_session_service_id' => ['required', 'integer', 'min:1'],
                'location' => ['required', 'array:status,latitude,longitude,accuracy_meters,captured_at'],
                'location.status' => ['required', Rule::in(['available', 'unavailable', 'permission_denied', 'timeout', 'unsupported'])],
                'location.latitude' => ['nullable', 'numeric', 'between:-90,90'],
                'location.longitude' => ['nullable', 'numeric', 'between:-180,180'],
                'location.accuracy_meters' => ['nullable', 'numeric', 'between:0,99999999.99'],
                'location.captured_at' => ['nullable', 'string', 'date', 'regex:'.self::TimestampPattern],
            ],
            default => [],
        };
    }

    /** @return list<string> */
    private function timestampRules(): array
    {
        return ['required', 'string', 'date', 'regex:'.self::TimestampPattern];
    }
}
