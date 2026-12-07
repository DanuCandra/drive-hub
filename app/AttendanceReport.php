<?php

namespace App;

use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class AttendanceReport
{
    private const int MINUTES_PER_DAY = 1440;

    private const int DURATION_COLUMN = 7;

    public function __construct(private AttendanceReportWorkbook $writer) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{path: string, filename: string, summary: array{total: int, completed: int, open: int, flagged: int, duration_minutes: int, driver_count?: int}}
     */
    public function workbook(string $period, array $filters): array
    {
        [$from, $to] = $this->range($filters);
        $sessions = $this->filteredSessions($filters, $from, $to);
        $summary = $this->reportSummary($this->withTotals(clone $sessions)->first());
        if ($period === 'monthly') {
            $drivers = $this->monthlyRows(clone $sessions, $filters)->get();
            $summary['driver_count'] = $drivers->count();
            $sheets = [[
                'name' => 'Rekap Driver',
                'headers' => ['NIK', 'Nama driver', 'Hari kerja', 'Belum absen pulang', 'Total jam kerja'],
                'widths' => [17, 30, 14, 22, 20],
                'duration_column' => 4,
                'rows' => $drivers->map(fn (object $driver): array => [
                    (string) $driver->driver_nik, $driver->driver_name, (int) $driver->work_days,
                    (int) $driver->open_days, $this->excelDuration($driver->duration_minutes),
                ]),
            ]];
            foreach ($drivers as $index => $driver) {
                $name = str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $driver->driver_name);
                $name = trim(preg_replace('/[\p{C}]+/u', '', $name) ?? '', " '");
                $label = rtrim(mb_substr(($index + 1).' - '.$name, 0, 31), " '");
                $detail = $this->exportRows((clone $sessions)->where('w.driver_id', $driver->driver_id), ['direction' => 'asc']);
                $sheets[] = $this->detailSheet($label, $this->monthlyDriverRows($detail));
            }
        } else {
            $detail = $this->exportRows($sessions, $filters);
            $sheets = [$this->detailSheet('Rincian Harian', $this->dailyExportRows($detail))];
        }

        return [
            'path' => $this->writer->write($sheets, "$from s.d. $to"),
            'filename' => $this->filename($period, $from, $to),
            'summary' => $summary,
        ];
    }

    /** @return array{path: string, filename: string, summary: array{total: int, completed: int, open: int, flagged: int, duration_minutes: int, driver_count?: int}} */
    public function monthlyWorkbook(string $from, string $to): array
    {
        return $this->workbook('monthly', ['date_from' => $from, 'date_to' => $to]);
    }

    /**
     * @param  Generator<int, list<string|int|float|null>>  $rows
     * @return array{name: string, headers: list<string>, widths: list<int>, duration_column: int, rows: Generator}
     */
    private function detailSheet(string $name, Generator $rows): array
    {
        $headers = [
            'Tanggal kerja', 'NIK', 'Nama driver', 'Jam masuk (WIB)', 'Lokasi masuk',
            'Jam pulang (WIB)', 'Lokasi pulang', 'Durasi kerja', 'Status', 'Ditutup oleh', 'Kendaraan',
        ];
        $widths = [16, 17, 28, 23, 24, 23, 24, 16, 34, 25, 38];

        return ['name' => $name, 'headers' => $headers, 'widths' => $widths, 'duration_column' => self::DURATION_COLUMN, 'rows' => $rows];
    }

    /** @return Generator<int, list<string|int|float|null>> */
    private function monthlyDriverRows(Builder $query): Generator
    {
        $month = null;
        $monthMinutes = null;
        $totalMinutes = null;
        $multipleMonths = false;
        foreach ($query->lazy(400) as $row) {
            $rowMonth = substr($row->service_date, 0, 7);
            if ($month !== null && $rowMonth !== $month) {
                yield $this->subtotalRow('Total '.$month, $monthMinutes);
                $monthMinutes = null;
                $multipleMonths = true;
            }
            $month = $rowMonth;
            if ($row->duration_minutes !== null) {
                $monthMinutes += (int) $row->duration_minutes;
                $totalMinutes += (int) $row->duration_minutes;
            }
            yield $this->exportRow($row);
        }
        if ($month !== null) {
            yield $this->subtotalRow('Total '.$month, $monthMinutes);
        }
        if ($multipleMonths) {
            yield $this->subtotalRow('Total periode', $totalMinutes);
        }
    }

    /** @return list<string|int|float|null> */
    private function subtotalRow(string $label, ?int $minutes): array
    {
        return [$label, ...array_fill(0, self::DURATION_COLUMN - 1, null), $this->excelDuration($minutes)];
    }

    public function filename(string $period, string $from, string $to): string
    {
        $label = $period === 'monthly' ? 'bulanan' : 'harian';

        return "AST-DriveHub-$label-$from-$to.xlsx";
    }

    /** @return array{total: int, completed: int, open: int, flagged: int, duration_minutes: int} */
    public function dailySummary(string $date): array
    {
        return $this->reportSummary($this->withTotals($this->filteredSessions([], $date, $date))->first());
    }

    /** @return array{total: int, completed: int, open: int, flagged: int, duration_minutes: int, driver_count: int} */
    public function monthlySummary(string $from, string $to): array
    {
        $sessions = $this->filteredSessions([], $from, $to);

        return $this->reportSummary($this->withTotals(clone $sessions)->first())
            + ['driver_count' => $sessions->distinct()->count('w.driver_id')];
    }

    /** @return array{total: int, completed: int, open: int, flagged: int, duration_minutes: int} */
    private function reportSummary(object $totals): array
    {
        return [
            'total' => (int) $totals->completed_sessions + (int) $totals->open_days,
            'completed' => (int) $totals->completed_sessions,
            'open' => (int) $totals->open_days,
            'flagged' => 0,
            'duration_minutes' => (int) $totals->duration_minutes,
        ];
    }

    /** @param array<string, mixed> $filters */
    private function exportRows(Builder $sessions, array $filters): Builder
    {
        $query = $this->withRevisionCount($this->dailyRows($sessions))->addSelect('assignment.selection_snapshot')->selectSub(
            DB::table('attendance_revisions as closing_revision')
                ->join('users as editor', 'editor.id', '=', 'closing_revision.revised_by_user_id')
                ->whereColumn('closing_revision.work_session_id', 'w.id')
                ->whereNull('closing_revision.before_end_at')->whereNotNull('closing_revision.after_end_at')
                ->orderBy('closing_revision.revision_number')->limit(1)->select('editor.name'),
            'closed_by_admin',
        );
        $this->orderDaily($query, $filters);

        return $query;
    }

    /** @return Generator<int, list<string|int|float|null>> */
    private function dailyExportRows(Builder $query): Generator
    {
        foreach ($query->lazy(400) as $row) {
            yield $this->exportRow($row);
        }
    }

    /** @return list<string|int|float|null> */
    private function exportRow(object $row): array
    {
        $assignment = json_decode($row->selection_snapshot ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $status = $row->status === 'completed' ? 'Selesai' : match ($row->destination_type) {
            'AST' => 'Menunggu Security',
            'MESS' => 'Menunggu konfirmasi penumpang',
            default => 'Sedang bekerja',
        };
        if ($row->correction_count > 0) {
            $status .= ' (dikoreksi)';
        }
        $vehicle = trim(($assignment['brand'] ?? '').' '.($assignment['model'] ?? ''));
        $vehicleLabel = implode(' · ', array_filter([$vehicle, $assignment['plate_number'] ?? null]));

        return [
            substr($row->service_date, 0, 10), (string) $row->driver_nik, $row->driver_name,
            $this->exportTime($row->recognized_start_at), $row->clock_in_location,
            $this->exportTime($row->recognized_end_at), $row->clock_out_location,
            $this->excelDuration($row->duration_minutes), $status, $row->clock_out_by ?? $row->closed_by_admin,
            $vehicleLabel === '' ? null : $vehicleLabel,
        ];
    }

    private function excelDuration(int|string|null $minutes): ?float
    {
        return $minutes === null ? null : (int) $minutes / self::MINUTES_PER_DAY;
    }

    private function exportTime(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->tz('Asia/Jakarta')->format('Y-m-d H:i:s');
    }

    /** @param array<string, mixed> $filters
     * @return array{string, string}
     */
    public function range(array $filters): array
    {
        if (isset($filters['month'])) {
            $month = CarbonImmutable::parse($filters['month'].'-01', 'Asia/Jakarta');

            return [$month->toDateString(), $month->endOfMonth()->toDateString()];
        }

        return [$filters['date_from'], $filters['date_to']];
    }

    /** @param array<string, mixed> $filters */
    public function filteredSessions(array $filters, string $from, string $to): Builder
    {
        $sessions = $this->sessions()->where('w.service_date', '>=', $from);
        if ($to !== '9999-12-31') {
            $sessions->where('w.service_date', '<', CarbonImmutable::parse($to, 'Asia/Jakarta')->addDay()->toDateString());
        }
        if (isset($filters['driver_id'])) {
            $sessions->where('w.driver_id', $filters['driver_id']);
        }
        if (($filters['q'] ?? '') !== '') {
            $term = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $filters['q']).'%';
            $sessions->where(fn (Builder $query): Builder => $query
                ->whereRaw("u.name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("u.nik LIKE ? ESCAPE '!'", [$term]));
        }

        return $sessions;
    }

    /** @param array<string, mixed> $filters */
    public function monthlyRows(Builder $sessions, array $filters): Builder
    {
        $sort = ['driver' => 'u.name', 'work_days' => 'work_days', 'open_days' => 'open_days', 'duration_minutes' => 'duration_minutes'][$filters['sort'] ?? 'driver'];

        return $this->withTotals($sessions->select(['w.driver_id', 'u.name as driver_name', 'u.nik as driver_nik']))
            ->groupBy(['w.driver_id', 'u.name', 'u.nik'])
            ->orderBy($sort, $filters['direction'] ?? 'asc')->orderBy('w.driver_id');
    }

    public function withTotals(Builder $sessions): Builder
    {
        return $sessions
            ->selectRaw('COUNT(DISTINCT CASE WHEN w.recognized_end_at IS NOT NULL THEN w.service_date END) AS work_days')
            ->selectRaw('COUNT(CASE WHEN w.recognized_end_at IS NOT NULL THEN 1 END) AS completed_sessions')
            ->selectRaw('COUNT(CASE WHEN w.recognized_end_at IS NULL THEN 1 END) AS open_days')
            ->selectRaw('SUM(CASE WHEN w.recognized_end_at IS NOT NULL THEN CAST(w.recognized_duration_minutes AS BIGINT) END) AS duration_minutes');
    }

    /** @return list<array{month: string, work_days: int, completed_sessions: int, open_days: int, duration_minutes: ?int}> */
    public function monthlyBreakdown(Builder $sessions): array
    {
        $month = $sessions->getConnection()->getDriverName() === 'sqlsrv'
            ? 'CONVERT(char(7), w.service_date, 126)'
            : 'SUBSTR(w.service_date, 1, 7)';

        return $this->withTotals($sessions->selectRaw("$month AS month_key"))
            ->groupByRaw($month)->orderBy('month_key')->get()
            ->map(fn (object $row): array => ['month' => $row->month_key] + $this->totals($row))->all();
    }

    /** @return array{work_days: int, completed_sessions: int, open_days: int, duration_minutes: ?int} */
    public function totals(object $row): array
    {
        return [
            'work_days' => (int) $row->work_days,
            'completed_sessions' => (int) $row->completed_sessions,
            'open_days' => (int) $row->open_days,
            'duration_minutes' => $row->duration_minutes === null ? null : (int) $row->duration_minutes,
        ];
    }

    /** @param array<string, mixed> $filters */
    public function orderDaily(Builder $sessions, array $filters): void
    {
        $sort = ['service_date' => 'w.service_date', 'driver' => 'u.name', 'start_at' => 'w.recognized_start_at', 'end_at' => 'w.recognized_end_at', 'duration_minutes' => 'duration_minutes', 'status' => 'status'][$filters['sort'] ?? 'service_date'];
        $sessions->orderBy($sort, $filters['direction'] ?? 'desc')->orderByDesc('w.id');
    }

    public function sessions(): Builder
    {
        return DB::table('work_sessions as w')
            ->join('drivers as d', 'd.id', '=', 'w.driver_id')
            ->join('users as u', 'u.id', '=', 'd.user_id');
    }

    public function dailyFields(Builder $sessions): Builder
    {
        return $sessions
            ->select(['w.id', 'w.driver_id', 'u.name as driver_name', 'u.nik as driver_nik', 'w.service_date', 'w.recognized_start_at', 'w.recognized_end_at'])
            ->selectRaw("CASE WHEN w.recognized_end_at IS NULL THEN 'open' ELSE 'completed' END AS status")
            ->selectRaw('CASE WHEN w.recognized_end_at IS NOT NULL THEN w.recognized_duration_minutes END AS duration_minutes');
    }

    public function dailyRows(Builder $sessions): Builder
    {
        return $this->dailyFields($sessions)
            ->leftJoin('attendance_events as cin', fn (JoinClause $join): JoinClause => $join->on('cin.work_session_id', '=', 'w.id')->where('cin.event_type', 'clock_in'))
            ->leftJoin('attendance_events as cout', fn (JoinClause $join): JoinClause => $join->on('cout.work_session_id', '=', 'w.id')->where('cout.event_type', 'clock_out'))
            ->leftJoin('users as closer', 'closer.id', '=', 'cout.recorded_by_user_id')
            ->leftJoin('return_assignments as assignment', fn (JoinClause $join): JoinClause => $join->on('assignment.work_session_id', '=', 'w.id')->whereNull('assignment.superseded_at'))
            ->addSelect(['cin.location_name as clock_in_location', 'cout.location_name as clock_out_location',
                'cout.actor_role as clock_out_role', 'closer.name as clock_out_by', 'assignment.destination_type']);
    }

    public function withRevisionCount(Builder $sessions): Builder
    {
        return $sessions->selectSub(
            DB::table('attendance_revisions as revision')->whereColumn('revision.work_session_id', 'w.id')->selectRaw('COUNT(*)'),
            'correction_count',
        );
    }
}
