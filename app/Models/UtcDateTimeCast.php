<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/** @implements CastsAttributes<CarbonImmutable, DateTimeInterface|string|int|float> */
class UtcDateTimeCast implements CastsAttributes
{
    /** @param array<string, mixed> $attributes */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?CarbonImmutable
    {
        return $value === null ? null : $this->instant($value);
    }

    /** @param array<string, mixed> $attributes */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : $this->instant($value)->format($model->getDateFormat());
    }

    private function instant(mixed $value): CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->utc();
        }

        if (is_int($value) || is_float($value)) {
            return CarbonImmutable::createFromTimestampUTC($value);
        }

        if (! is_string($value) || trim($value) === '') {
            throw new InvalidArgumentException('A timestamp must be a non-empty date-time value.');
        }

        return CarbonImmutable::parse($value, 'UTC')->utc();
    }
}
