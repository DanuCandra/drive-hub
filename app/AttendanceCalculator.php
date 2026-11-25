<?php

namespace App;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

class AttendanceCalculator
{
    /**
     * @return array{start_at: ?DateTimeImmutable, end_at: ?DateTimeImmutable, duration_seconds: ?float, duration_minutes: ?int}
     */
    public function calculate(
        string $originType,
        ?DateTimeImmutable $boardedAt,
        ?int $outboundMinutes,
        string $destinationType,
        ?DateTimeImmutable $alightedAt,
        ?int $returnMinutes,
    ): array {
        if (! in_array($originType, ['AST', 'MESS'], true) || ! in_array($destinationType, ['AST', 'MESS'], true)) {
            throw new InvalidArgumentException('Kategori asal dan tujuan harus AST atau MESS.');
        }

        if (($outboundMinutes !== null && $outboundMinutes < 0) || ($returnMinutes !== null && $returnMinutes < 0)) {
            throw new InvalidArgumentException('Standar waktu tempuh tidak boleh negatif.');
        }

        $this->ensureStorableTime($boardedAt);
        $this->ensureStorableTime($alightedAt);

        $startAt = $originType === 'MESS'
            ? $boardedAt
            : ($boardedAt !== null && $outboundMinutes !== null
                ? $boardedAt->sub(new DateInterval('PT'.$outboundMinutes.'M'))
                : null);
        $endAt = $destinationType === 'MESS'
            ? $alightedAt
            : ($alightedAt !== null && $returnMinutes !== null
                ? $alightedAt->add(new DateInterval('PT'.$returnMinutes.'M'))
                : null);

        $this->ensureStorableTime($startAt);
        $this->ensureStorableTime($endAt);

        $durationMicroseconds = $startAt !== null && $endAt !== null
            ? $this->timestampMicroseconds($endAt) - $this->timestampMicroseconds($startAt)
            : null;

        if ($durationMicroseconds !== null && $durationMicroseconds < 0) {
            throw new InvalidArgumentException('Waktu pulang tidak boleh sebelum waktu masuk.');
        }

        return [
            'start_at' => $startAt,
            'end_at' => $endAt,
            'duration_seconds' => $durationMicroseconds !== null ? $durationMicroseconds / 1000000.0 : null,
            'duration_minutes' => $durationMicroseconds !== null && $durationMicroseconds % 60000000 === 0
                ? intdiv($durationMicroseconds, 60000000)
                : null,
        ];
    }

    private function ensureStorableTime(?DateTimeImmutable $time): void
    {
        $utcYear = $time !== null ? (int) $time->setTimezone(new DateTimeZone('UTC'))->format('Y') : null;

        if ($utcYear !== null && ($utcYear < 1 || $utcYear > 9999)) {
            throw new InvalidArgumentException('Waktu berada di luar rentang penyimpanan SQL Server.');
        }
    }

    private function timestampMicroseconds(DateTimeImmutable $time): int
    {
        return $time->getTimestamp() * 1000000 + (int) $time->format('u');
    }
}
