<?php

namespace App;

use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

class AttendanceReport
{
    private const array EMPTY_SUMMARY = ['total' => 0, 'completed' => 0, 'open' => 0, 'flagged' => 0, 'duration_minutes' => 0];

    public function __construct(
        private AttendanceReportWorkbook $writer,
        private ReturnAttendanceComparison $comparison,
        private ReturnAttendanceReview $reviews,
    ) {}

    /** @param array<string, mixed> $filters
     * @return array{path: string, filename: string, summary: array{total: int, completed: int, open: int, flagged: int, duration_minutes: int}}
     */
    public function workbook(string $period, array $filters): array
    {
        [$from, $to] = $this->range($filters);
        $sessions = $this->filteredSessions($filters, $from, $to);
        $sheets = [];
        $summary = self::EMPTY_SUMMARY;
        if ($period === 'monthly') {
            $sheets[] = [
                'name' => 'Rekap Bulanan',
                'headers' => ['NIK', 'Driver', 'Hari kerja', 'Belum absen pulang', 'Total waktu kerja'],
                'widths' => [17, 30, 15, 24, 22],
                'duration_column' => 4,
                'rows' => $this->monthlyRows(clone $sessions, $filters)->lazy(400)->map(fn (object $row): array => [
                    [(string) $row->driver_nik, $row->driver_name, (int) $row->work_days, (int) $row->open_days, $row->duration_minutes === null ? null : (int) $row->duration_minutes / 1440], false,
                ]),
            ];
        }
        $detail = $this->dailyEvidence($sessions, $period === 'daily' ? $filters : []);
        $sheets[] = $this->detailSheet('Rincian Harian', $this->dailyExportRows($detail, $summary));
        $file = $this->writer->write($sheets, "$from s.d. $to");

        return ['path' => $file, 'filename' => $this->filename($period, $from, $to), 'summary' => $summary];
    }

    /** @return array{path: string, filename: string, summary: array{total: int, completed: int, open: int, flagged: int, duration_minutes: int, driver_count: int}} */
    public function monthlyWorkbook(string $from, string $to): array
    {
        $drivers = $this->monthlyRows($this->filteredSessions([], $from, $to), [])->get();
        $summary = self::EMPTY_SUMMARY + ['driver_count' => $drivers->count()];
        $sheets = [[
            'name' => 'Rekap Driver',
            'headers' => ['NIK', 'Driver', 'Hari kerja', 'Belum absen pulang', 'Total waktu kerja'],
            'widths' => [17, 30, 15, 24, 22],
            'duration_column' => 4,
            'rows' => $drivers->map(fn (object $driver): array => [[
                (string) $driver->driver_nik, $driver->driver_name, (int) $driver->work_days,
                (int) $driver->open_days, (int) $driver->duration_minutes / 1440,
            ], false]),
        ]];
        foreach ($drivers as $index => $driver) {
            $name = str_replace(['[', ']', ':', '*', '?', '/', '\\'], ' ', $driver->driver_name);
            $name = trim(preg_replace('/[\p{C}]+/u', '', $name) ?? '', " '");
            $label = rtrim(mb_substr(($index + 1).' - '.$name, 0, 31), " '");
            $driverSessions = $this->filteredSessions(['driver_id' => $driver->driver_id], $from, $to);
            $rows = $this->dailyEvidence($driverSessions, ['direction' => 'asc']);
            $sheets[] = $this->detailSheet($label, $this->monthlyDriverRows($rows, $summary, $from, $to));
        }
        $file = $this->writer->write($sheets, "$from s.d. $to");

        return ['path' => $file, 'filename' => $this->filename('monthly', $from, $to), 'summary' => $summary];
    }

    /** @param Generator<int, array{list<string|int|float|null>, bool}> $rows
     * @return array{name: string, headers: list<string>, widths: list<int>, duration_column: int, rows: Generator}
     */
    private function detailSheet(string $name, Generator $rows): array
    {
        return [
            'name' => $name,
            'headers' => ['Tanggal', 'NIK', 'Driver', 'Masuk tercatat (WIB)', 'Lokasi masuk', 'Masuk diakui (WIB)', 'Pulang tercatat (WIB)', 'Lokasi pulang', 'Pulang diakui (WIB)', 'Waktu kerja', 'Status absensi', 'User dijemput', 'Kendaraan berangkat', 'Drive In berangkat (WIB)', 'User naik (WIB)', 'User diantar', 'Kendaraan pulang', 'Drive In pulang (WIB)', 'User turun (WIB)', 'Target tiba AST (WIB)', 'Standar (menit)', 'Jeda aktual (menit)', 'Selisih (menit)', 'Toleransi (menit)', 'Status selisih'],
            'widths' => [14, 17, 28, 23, 23, 23, 23, 23, 23, 16, 17, 26, 23, 25, 23, 26, 23, 23, 23, 24, 17, 20, 17, 18, 34],
            'duration_column' => 9,
            'rows' => $rows,
        ];
    }

    /** @param array{total: int, completed: int, open: int, flagged: int, duration_minutes: int, driver_count: int} $summary
     * @return Generator<int, array{list<string|int|float|null>, bool}>
     */
    private function monthlyDriverRows(Builder $query, array &$summary, string $from, string $to): Generator
    {
        $month = CarbonImmutable::parse($from, 'Asia/Jakarta')->startOfMonth();
        $monthMinutes = 0;
        $totalMinutes = 0;
        foreach ($this->dailyExportRows($query, $summary) as [$values, $flagged, $minutes]) {
            while ($values[0] > $month->endOfMonth()->toDateString()) {
                yield $this->subtotalRow('Total '.$month->format('Y-m'), $monthMinutes);
                $monthMinutes = 0;
                $month = $month->addMonth();
            }
            $monthMinutes += $minutes;
            $totalMinutes += $minutes;
            yield [$values, $flagged];
        }
        while ($month->toDateString() <= $to) {
            yield $this->subtotalRow('Total '.$month->format('Y-m'), $monthMinutes);
            $monthMinutes = 0;
            $month = $month->addMonth();
        }
        if (substr($from, 0, 7) !== substr($to, 0, 7)) {
            yield $this->subtotalRow('Total periode', $totalMinutes);
        }
    }

    /** @return array{list<string|int|float|null>, bool} */
    private function subtotalRow(string $label, int $minutes): array
    {
        return [[$label, ...array_fill(0, 8, null), $minutes / 1440], false];
    }

    public function filename(string $period, string $from, string $to): string
    {
        $label = $period === 'monthly' ? 'bulanan' : 'harian';

        return "AST-DriveHub-$label-$from-$to.xlsx";
    }

    /** @return array{total: int, completed: int, open: int, flagged: int, duration_minutes: int} */
    public function dailySummary(string $date): array
    {
        $summary = self::EMPTY_SUMMARY;
        $rows = $this->dailyEvidence($this->filteredSessions([], $date, $date), []);
        iterator_count($this->dailyExportRows($rows, $summary));

        return $summary;
    }

    /** @param array<string, mixed> $filters */
    private function dailyEvidence(Builder $sessions, array $filters): Builder
    {
        $query = $this->comparison->withEvidence($this->dailyFields($sessions)->addSelect('w.calculation_snapshot'))
            ->leftJoin('work_session_services as departing', fn (JoinClause $join): JoinClause => $join->on('departing.work_session_id', '=', 'w.id')->where('departing.phase', 'departure'))
            ->leftJoin('service_events as departure_start', fn (JoinClause $join): JoinClause => $join->on('departure_start.work_session_service_id', '=', 'departing.id')->where('departure_start.event_type', 'drive_in'))
            ->leftJoin('service_events as boarded', fn (JoinClause $join): JoinClause => $join->on('boarded.work_session_service_id', '=', 'departing.id')->where('boarded.event_type', 'user_boarded'))
            ->leftJoin('service_events as return_start', fn (JoinClause $join): JoinClause => $join->on('return_start.work_session_service_id', '=', 'returning.id')->where('return_start.event_type', 'drive_in'))
            ->addSelect(['departing.selection_snapshot as departure_selection_snapshot', 'departure_start.recorded_at as departure_at', 'boarded.recorded_at as boarded_at', 'return_start.recorded_at as return_at']);
        $this->orderDaily($query, $filters);

        return $query;
    }

    /** @param array{total: int, completed: int, open: int, flagged: int, duration_minutes: int} $summary
     * @return Generator<int, array{list<string|int|float|null>, bool, int}>
     */
    private function dailyExportRows(Builder $query, array &$summary): Generator
    {
        foreach ($query->lazy(400)->chunk(400) as $chunk) {
            $rows = $chunk->collect();
            $this->reviews->decorateRows($rows, $this->comparison);
            foreach ($rows as $row) {
                $return = $row->return_comparison;
                $summary['total']++;
                $summary[$row->status === 'completed' ? 'completed' : 'open']++;
                $summary['flagged'] += (int) $return['needs_attention'];
                $summary['duration_minutes'] += (int) $row->duration_minutes;
                $location = json_decode($row->clock_in_snapshot ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $departure = json_decode($row->departure_selection_snapshot ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $returnService = json_decode($row->return_selection_snapshot ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $status = $return['reviewed'] ? 'Ditinjau wajar' : match ($return['status']) {
                    'late' => 'Melebihi batas', 'within' => 'Dalam batas',
                    'pending_late' => 'Belum absen, melewati batas', 'pending' => 'Belum absen pulang',
                    'unconfigured' => 'Toleransi belum diatur', default => 'Belum bisa dibandingkan',
                };
                yield [[
                    substr($row->service_date, 0, 10), (string) $row->driver_nik, $row->driver_name,
                    $this->exportTime($row->clock_in_at), $location['location']['name'] ?? $location['name'] ?? null,
                    $this->exportTime($row->recognized_start_at), $this->exportTime($row->clock_out_at),
                    $return['destination_name'], $this->exportTime($row->recognized_end_at),
                    $row->duration_minutes === null ? null : (int) $row->duration_minutes / 1440,
                    $row->status === 'completed' ? 'Selesai' : 'Berjalan',
                    $departure['user_name'] ?? null, $departure['plate_number'] ?? null,
                    $this->exportTime($row->departure_at), $this->exportTime($row->boarded_at),
                    $return['user_name'], $returnService['plate_number'] ?? null, $this->exportTime($row->return_at),
                    $this->exportTime($return['dropoff_at']), $this->exportTime($return['target_arrival_at']),
                    $return['standard_minutes'], $return['actual_minutes'], $return['deviation_minutes'], $return['tolerance_minutes'], $status,
                ], $return['needs_attention'], (int) $row->duration_minutes];
            }
        }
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
        $sort = ['driver' => 'u.name', 'work_days' => 'work_days', 'duration_minutes' => 'duration_minutes'][$filters['sort'] ?? 'driver'];

        return $sessions->select(['w.driver_id', 'u.name as driver_name', 'u.nik as driver_nik'])
            ->groupBy(['w.driver_id', 'u.name', 'u.nik'])
            ->selectRaw("COUNT(CASE WHEN w.status = 'completed' THEN w.recognized_duration_minutes END) AS work_days")
            ->selectRaw("COUNT(CASE WHEN w.status = 'open' THEN 1 END) AS open_days")
            ->selectRaw("SUM(CASE WHEN w.status = 'completed' THEN CAST(w.recognized_duration_minutes AS BIGINT) END) AS duration_minutes")
            ->orderBy($sort, $filters['direction'] ?? 'asc')->orderBy('w.driver_id');
    }

    /** @param array<string, mixed> $filters */
    public function orderDaily(Builder $sessions, array $filters): void
    {
        $sort = ['service_date' => 'w.service_date', 'driver' => 'u.name', 'start_at' => 'w.recognized_start_at', 'end_at' => 'w.recognized_end_at', 'duration_minutes' => 'duration_minutes', 'status' => 'w.status'][$filters['sort'] ?? 'service_date'];
        $sessions->orderBy($sort, $filters['direction'] ?? 'desc')->orderByDesc('w.id');
    }

    public function sessions(): Builder
    {
        return DB::table('work_sessions as w')
            ->join('drivers as d', 'd.id', '=', 'w.driver_id')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->whereIn('w.status', ['open', 'completed']);
    }

    public function dailyFields(Builder $sessions): Builder
    {
        return $sessions
            ->select(['w.id', 'w.driver_id', 'u.name as driver_name', 'u.nik as driver_nik', 'w.service_date', 'w.status', 'w.recognized_start_at', 'w.recognized_end_at'])
            ->selectRaw("CASE WHEN w.status = 'completed' THEN w.recognized_duration_minutes END AS duration_minutes");
    }
}
