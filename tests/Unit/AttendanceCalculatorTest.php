<?php

namespace Tests\Unit;

use App\AttendanceCalculator;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AttendanceCalculatorTest extends TestCase
{
    #[DataProvider('serviceModes')]
    public function test_actual_confirmations_and_independent_service_modes_determine_work_time(
        string $origin,
        string $destination,
        string $expectedStart,
        string $expectedEnd,
        int $expectedMinutes,
    ): void {
        $boardedAt = new DateTimeImmutable('2026-11-23T05:55:00+07:00');
        $alightedAt = new DateTimeImmutable('2026-11-23T19:00:00+07:00');

        $result = (new AttendanceCalculator)->calculate($origin, $boardedAt, 30, $destination, $alightedAt, 45);

        $this->assertSame($expectedStart, $result['start_at']?->format('Y-m-d H:i:sP'));
        $this->assertSame($expectedEnd, $result['end_at']?->format('Y-m-d H:i:sP'));
        $this->assertSame($expectedMinutes, $result['duration_minutes']);
    }

    /** @return array<string, array{string, string, string, string, int}> */
    public static function serviceModes(): array
    {
        return [
            'AST morning and AST return with different standards' => ['AST', 'AST', '2026-11-23 05:25:00+07:00', '2026-11-23 19:45:00+07:00', 860],
            'AST morning and MESS return' => ['AST', 'MESS', '2026-11-23 05:25:00+07:00', '2026-11-23 19:00:00+07:00', 815],
            'MESS morning and AST return' => ['MESS', 'AST', '2026-11-23 05:55:00+07:00', '2026-11-23 19:45:00+07:00', 830],
            'MESS morning and MESS return without an extra fifteen minutes' => ['MESS', 'MESS', '2026-11-23 05:55:00+07:00', '2026-11-23 19:00:00+07:00', 785],
        ];
    }

    public function test_missing_confirmation_never_becomes_a_schedule_or_zero_duration(): void
    {
        $result = (new AttendanceCalculator)->calculate('AST', null, 30, 'MESS', null, null);

        $this->assertSame([
            'start_at' => null,
            'end_at' => null,
            'duration_seconds' => null,
            'duration_minutes' => null,
        ], $result);
    }

    public function test_unconfigured_ast_standards_leave_results_pending_while_zero_standards_are_valid(): void
    {
        $boardedAt = new DateTimeImmutable('2026-11-23T06:00:00+07:00');
        $alightedAt = new DateTimeImmutable('2026-11-23T19:00:00+07:00');
        $calculator = new AttendanceCalculator;

        $pending = $calculator->calculate('AST', $boardedAt, null, 'AST', $alightedAt, null);
        $zero = $calculator->calculate('AST', $boardedAt, 0, 'AST', $alightedAt, 0);

        $this->assertNull($pending['start_at']);
        $this->assertNull($pending['end_at']);
        $this->assertNull($pending['duration_seconds']);
        $this->assertSame('2026-11-23 06:00:00', $zero['start_at']?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-23 19:00:00', $zero['end_at']?->format('Y-m-d H:i:s'));
        $this->assertSame(780, $zero['duration_minutes']);
    }

    public function test_a_known_return_is_preserved_while_the_morning_confirmation_is_missing(): void
    {
        $alightedAt = new DateTimeImmutable('2026-11-23T19:00:00+07:00');

        $result = (new AttendanceCalculator)->calculate('AST', null, 30, 'AST', $alightedAt, 45);

        $this->assertNull($result['start_at']);
        $this->assertSame('2026-11-23 19:45:00', $result['end_at']?->format('Y-m-d H:i:s'));
        $this->assertNull($result['duration_seconds']);
        $this->assertNull($result['duration_minutes']);
    }

    public function test_full_dates_allow_overnight_work_across_a_month_boundary(): void
    {
        $boardedAt = new DateTimeImmutable('2026-11-30T06:00:00+07:00');
        $alightedAt = new DateTimeImmutable('2026-12-01T03:00:00+07:00');

        $result = (new AttendanceCalculator)->calculate('MESS', $boardedAt, null, 'MESS', $alightedAt, null);

        $this->assertSame('2026-12-01', $result['end_at']?->format('Y-m-d'));
        $this->assertSame(75600.0, $result['duration_seconds']);
        $this->assertSame(1260, $result['duration_minutes']);
    }

    public function test_timestamp_precision_and_fractional_minutes_are_preserved_without_rounding(): void
    {
        $boardedAt = new DateTimeImmutable('2026-11-23T05:55:03.123456+07:00');
        $alightedAt = new DateTimeImmutable('2026-11-23T06:00:04.654321+07:00');

        $result = (new AttendanceCalculator)->calculate('AST', $boardedAt, 30, 'MESS', $alightedAt, null);

        $this->assertSame('05:25:03.123456', $result['start_at']?->format('H:i:s.u'));
        $this->assertSame('06:00:04.654321', $result['end_at']?->format('H:i:s.u'));
        $this->assertSame(2101.530865, $result['duration_seconds']);
        $this->assertNull($result['duration_minutes']);
    }

    public function test_duration_compares_actual_instants_across_timezones(): void
    {
        $boardedAt = new DateTimeImmutable('2026-11-23T06:00:00+07:00');
        $alightedAt = new DateTimeImmutable('2026-11-22T23:01:00Z');

        $result = (new AttendanceCalculator)->calculate('MESS', $boardedAt, null, 'MESS', $alightedAt, null);

        $this->assertSame(60.0, $result['duration_seconds']);
        $this->assertSame(1, $result['duration_minutes']);
    }

    public function test_equal_times_produce_a_real_zero_duration(): void
    {
        $time = new DateTimeImmutable('2026-11-23T06:00:00+07:00');

        $result = (new AttendanceCalculator)->calculate('MESS', $time, null, 'MESS', $time, null);

        $this->assertSame(0.0, $result['duration_seconds']);
        $this->assertSame(0, $result['duration_minutes']);
    }

    public function test_negative_chronology_is_rejected_without_clamping(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new AttendanceCalculator)->calculate('MESS', new DateTimeImmutable('2026-11-23T06:00:00+07:00'), null, 'MESS', new DateTimeImmutable('2026-11-23T05:59:59.999999+07:00'), null);
    }

    #[DataProvider('invalidInputs')]
    public function test_invalid_categories_and_negative_standards_are_rejected(string $origin, ?int $outbound, string $destination, ?int $return): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new AttendanceCalculator)->calculate($origin, null, $outbound, $destination, null, $return);
    }

    /** @return array<string, array{string, ?int, string, ?int}> */
    public static function invalidInputs(): array
    {
        return [
            'invalid origin' => ['ast', null, 'MESS', null],
            'invalid return destination' => ['AST', null, 'OTHER', null],
            'negative outbound standard' => ['MESS', -1, 'MESS', null],
            'negative return standard' => ['MESS', null, 'MESS', -1],
        ];
    }

    #[DataProvider('outOfRangeTimes')]
    public function test_unstorable_dates_and_formula_overflow_are_rejected(string $origin, string $boarding, ?int $outbound, string $destination, string $alighting, ?int $return): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new AttendanceCalculator)->calculate($origin, new DateTimeImmutable($boarding), $outbound, $destination, new DateTimeImmutable($alighting), $return);
    }

    /** @return array<string, array{string, string, ?int, string, string, ?int}> */
    public static function outOfRangeTimes(): array
    {
        return [
            'unsupported input year' => ['MESS', '0000-12-31T06:00:00Z', null, 'MESS', '0001-01-01T06:00:00Z', null],
            'local minimum precedes SQL minimum in UTC' => ['MESS', '0001-01-01T00:00:00+07:00', null, 'MESS', '0001-01-01T08:00:00+07:00', null],
            'start before SQL minimum' => ['AST', '0001-01-01T00:00:00Z', 1, 'MESS', '0001-01-01T01:00:00Z', null],
            'return after SQL maximum' => ['MESS', '9999-12-31T22:00:00Z', null, 'AST', '9999-12-31T23:59:59.999999Z', 1],
        ];
    }
}
