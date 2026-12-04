<?php

namespace App;

use Carbon\CarbonImmutable;

class MonthlyReportPeriod
{
    /** @return array{string, string} */
    public static function range(CarbonImmutable $now, ?object $schedule): array
    {
        $previous = $now->startOfMonth()->subMonth();
        $from = $schedule->period_from_month ?? $previous->toDateString();
        $to = $schedule->period_to_month ?? $previous->toDateString();

        return [
            substr($from, 0, 10),
            CarbonImmutable::parse(substr($to, 0, 10), $now->timezone)->endOfMonth()->toDateString(),
        ];
    }

    public static function isDue(CarbonImmutable $now, object $schedule): bool
    {
        $sendDate = isset($schedule->send_on_date)
            ? substr($schedule->send_on_date, 0, 10)
            : $now->setDay(min((int) $schedule->day_of_month, $now->daysInMonth))->toDateString();

        return $now->format('Y-m-d H:i') >= $sendDate.' '.substr($schedule->send_time, 0, 5);
    }
}
