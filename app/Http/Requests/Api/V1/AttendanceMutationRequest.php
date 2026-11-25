<?php

namespace App\Http\Requests\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AttendanceMutationRequest extends FormRequest
{
    private const string TimestampPattern = '/^\d{4}-\d{2}-\d{2}T(?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d{1,6})?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)$/D';

    public function authorize(): bool
    {
        $actor = $this->user();
        if (! $actor?->is_active) {
            return false;
        }

        return match ($this->route()->getActionMethod()) {
            'store', 'selectService', 'addNote' => $actor->role === 'driver',
            'confirm' => $actor->role === 'user',
            'revise' => Gate::forUser($actor)->allows('attendance.view') && Gate::forUser($actor)->allows('attendance.edit'),
            'review' => Gate::forUser($actor)->allows('attendance.view') && Gate::forUser($actor)->allows('attendance.review'),
            default => false,
        };
    }

    protected function prepareForValidation(): void
    {
        foreach (['body', 'reason', 'evidence'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }
        if (is_string($this->input('idempotency_key'))) {
            $this->merge(['idempotency_key' => strtolower($this->input('idempotency_key'))]);
        }
        if ($this->route()->getActionMethod() === 'confirm' && ! $this->exists('location')) {
            $this->merge(['location' => ['status' => 'unavailable']]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $ids = ['passenger_id' => ['required', 'integer', 'min:1'], 'vehicle_id' => ['required', 'integer', 'min:1']];
        $version = ['lock_version' => ['required', 'integer', 'between:0,2147483647']];
        $reason = ['reason' => ['nullable', 'string', 'max:2000']];

        return match ($this->route()->getActionMethod()) {
            'store' => [...$ids, 'origin_type' => ['required', Rule::in(['AST', 'MESS'])]],
            'selectService' => [...$ids, ...$version,
                $this->route('phase') === 'departure' ? 'origin_type' : 'destination_type' => ['required', Rule::in(['AST', 'MESS'])]],
            'confirm' => [
                ...$version,
                'idempotency_key' => ['required', 'uuid'],
                'location' => ['required', 'array:status,latitude,longitude,accuracy_meters,captured_at'],
                'location.status' => ['required', Rule::in(['available', 'unavailable', 'permission_denied', 'timeout', 'unsupported'])],
                'location.latitude' => ['nullable', 'numeric', 'between:-90,90'],
                'location.longitude' => ['nullable', 'numeric', 'between:-180,180'],
                'location.accuracy_meters' => ['nullable', 'numeric', 'between:0,99999999.99'],
                'location.captured_at' => ['nullable', 'string', 'date', 'regex:'.self::TimestampPattern],
            ],
            'addNote' => [...$version, 'phase' => ['required', Rule::in(['departure', 'return'])], 'body' => ['required', 'string', 'max:2000']],
            'revise' => [...$version, ...$reason,
                'recognized_start_at' => ['sometimes', 'required', 'string', 'date', 'regex:'.self::TimestampPattern],
                'recognized_end_at' => ['sometimes', 'required', 'string', 'date', 'regex:'.self::TimestampPattern],
                'authorize_departure' => ['sometimes', 'boolean:strict'],
                'evidence' => ['nullable', 'string', 'max:4000'],
            ],
            'review' => [...$version, ...$reason, 'action' => ['required', Rule::in(['verified', 'reopened', 'commented'])]],
            default => [],
        };
    }

    /** @return list<\Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $allowed = array_unique(array_map(fn (string $field): string => explode('.', $field)[0], array_keys($this->rules())));
            foreach (array_diff(array_keys($this->all()), $allowed) as $field) {
                $validator->errors()->add($field, 'Field ini tidak dapat diatur melalui aksi ini.');
            }
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            foreach (['recognized_start_at', 'recognized_end_at', 'location.captured_at'] as $field) {
                if ($this->filled($field)) {
                    $year = CarbonImmutable::parse($this->input($field))->utc()->year;
                    if ($year < 1 || $year > 9999) {
                        $validator->errors()->add($field, 'Waktu berada di luar rentang penyimpanan.');
                    }
                }
            }
            if ($this->route()->getActionMethod() === 'revise') {
                if (! $this->has('recognized_start_at') && ! $this->has('recognized_end_at')) {
                    $validator->errors()->add('recognized_start_at', 'Isi waktu masuk atau pulang yang diakui.');
                }
                if ($this->boolean('authorize_departure') && ! $this->has('recognized_start_at')) {
                    $validator->errors()->add('recognized_start_at', 'Pengesahan berangkat memerlukan waktu masuk yang diakui.');
                }
            }
            if ($this->route()->getActionMethod() === 'confirm') {
                $location = $this->input('location');
                foreach (['latitude', 'longitude', 'accuracy_meters', 'captured_at'] as $field) {
                    if ($location['status'] === 'available' && $field !== 'accuracy_meters' && ($location[$field] ?? null) === null) {
                        $validator->errors()->add('location.'.$field, 'Lengkapi lokasi yang tersedia.');
                    } elseif ($location['status'] !== 'available' && ($location[$field] ?? null) !== null) {
                        $validator->errors()->add('location.'.$field, 'Lokasi yang tidak tersedia tidak boleh berisi koordinat atau waktu rekaan.');
                    }
                }
            }
        }];
    }
}
