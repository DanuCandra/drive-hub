<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReturnAttendanceComparison
{
    public function withEvidence(Builder $sessions): Builder
    {
        return $sessions
            ->leftJoin('attendance_events as clock_in', fn (JoinClause $join): JoinClause => $join->on('clock_in.work_session_id', '=', 'w.id')->where('clock_in.event_type', 'clock_in'))
            ->leftJoin('attendance_events as clock_out', fn (JoinClause $join): JoinClause => $join->on('clock_out.work_session_id', '=', 'w.id')->where('clock_out.event_type', 'clock_out'))
            ->leftJoin('work_session_services as returning', fn (JoinClause $join): JoinClause => $join->on('returning.work_session_id', '=', 'w.id')->where('returning.phase', 'return'))
            ->leftJoin('service_events as dropped', fn (JoinClause $join): JoinClause => $join->on('dropped.work_session_service_id', '=', 'returning.id')->where('dropped.event_type', 'user_dropped_off'))
            ->addSelect([
                'returning.id as return_service_id', 'returning.selection_snapshot as return_selection_snapshot',
                'dropped.id as dropoff_event_id', 'dropped.recorded_at as dropoff_at',
                'clock_out.id as clock_out_event_id', 'clock_out.location_id as clock_out_location_id',
                'clock_in.recorded_at as clock_in_at', 'clock_out.recorded_at as clock_out_at',
                'clock_in.location_id as clock_in_location_id', 'clock_in.location_snapshot as clock_in_snapshot',
                'clock_out.location_snapshot as clock_out_snapshot',
            ]);
    }

    /** @return Collection<int, object> */
    public function locations(bool $lock = false): Collection
    {
        $query = DB::table('locations')->select(['id', 'name', 'type', 'return_late_tolerance_minutes']);
        if ($lock) {
            $query->sharedLock();
        }

        return $query->get()->keyBy('id');
    }

    /** @return array<string, mixed> */
    public function capture(?object $service, ?object $dropoff, ?object $clockOut): array
    {
        $selection = $this->decode($service?->selection_snapshot);
        $locationSnapshot = $this->decode($clockOut?->location_snapshot);
        $location = $locationSnapshot['location'] ?? $locationSnapshot;
        $result = [
            'return_service_id' => $service === null ? null : (string) $service->id,
            'dropoff_event_id' => $dropoff === null ? null : (string) $dropoff->id,
            'clock_out_event_id' => $clockOut === null ? null : (string) $clockOut->id,
            'user_name' => $selection['user_name'] ?? null,
            'destination_name' => $location['name'] ?? null, 'destination_type' => $location['type'] ?? null,
            'dropoff_at' => $dropoff === null ? null : CarbonImmutable::parse($dropoff->recorded_at, 'UTC')->toISOString(),
            'clock_out_at' => $clockOut === null ? null : CarbonImmutable::parse($clockOut->recorded_at, 'UTC')->toISOString(),
            'basis' => null, 'actual_minutes' => null, 'standard_minutes' => null, 'deviation_minutes' => null,
            'reason' => null,
        ];
        if ($clockOut === null) {
            return array_replace($result, ['reason' => 'missing_clock_out']);
        }
        if ($service === null || $dropoff === null) {
            return array_replace($result, ['reason' => 'missing_dropoff']);
        }
        $seconds = CarbonImmutable::parse($dropoff->recorded_at, 'UTC')->diffInSeconds(CarbonImmutable::parse($clockOut->recorded_at, 'UTC'), false);
        if ($seconds < 0) {
            return array_replace($result, ['reason' => 'invalid_order']);
        }
        $result['actual_minutes'] = (int) floor($seconds / 60);
        if ($clockOut->location_id === null || (isset($locationSnapshot['status']) && $locationSnapshot['status'] !== 'inside')) {
            return array_replace($result, ['reason' => 'missing_location']);
        }
        $standard = null;
        if (($location['type'] ?? null) === 'AST') {
            $result['basis'] = 'AST';
            $standard = $this->astMinutes($selection);
        } elseif (($location['type'] ?? null) === 'MESS' && ($selection['origin_type'] ?? null) === 'MESS'
            && (string) ($selection['mess_location_id'] ?? '') === (string) $clockOut->location_id) {
            $result['basis'] = 'MESS';
            $standard = 0;
        }
        if ($standard === null) {
            return array_replace($result, ['reason' => 'missing_standard']);
        }

        return array_replace($result, ['standard_minutes' => $standard, 'deviation_minutes' => $result['actual_minutes'] - $standard]);
    }

    /** @param Collection<int, object> $locations
     * @return array<string, mixed>
     */
    public function evaluate(object $session, ?object $service, ?object $dropoff, ?object $clockOut, Collection $locations, ?int $clockInLocationId = null): array
    {
        $stored = $this->decode($session->calculation_snapshot ?? null);
        $result = $stored['return_comparison'] ?? $this->capture($service, $dropoff, $clockOut);
        $pending = $session->status === 'open';
        $dropoffAt = isset($result['dropoff_at']) ? CarbonImmutable::parse($result['dropoff_at']) : null;
        $destination = $clockOut?->location_id === null ? null : $locations->get($clockOut->location_id);
        if ($pending && $dropoffAt && $clockOut === null) {
            $selection = $this->decode($service?->selection_snapshot);
            $origin = $selection['origin_type'] ?? null;
            $destination = $this->plannedLocation($selection, $locations, $clockInLocationId);
            $result = array_replace($result, [
                'destination_name' => $destination?->name,
                'destination_type' => $origin,
                'basis' => $origin,
                'standard_minutes' => match ($origin) {
                    'AST' => $this->astMinutes($selection),
                    'MESS' => 0,
                    default => null,
                },
            ]);
        }

        $standard = $result['standard_minutes'];
        $tolerance = $destination?->return_late_tolerance_minutes;
        $tolerance = $tolerance === null ? null : (int) $tolerance;
        $target = $standard === null ? null : $dropoffAt?->addMinutes($standard);
        $warningAt = $tolerance === null ? null : $target?->addMinutes($tolerance);
        $status = 'unavailable';
        $overdueMinutes = null;
        if ($pending) {
            $now = CarbonImmutable::now('UTC');
            $late = $warningAt !== null && $now->greaterThan($warningAt);
            $status = $late ? 'pending_late' : 'pending';
            $overdueMinutes = $late ? (int) floor($warningAt->diffInMinutes($now)) : null;
        } elseif ($session->status === 'cancelled') {
            $status = 'cancelled';
        } elseif ($result['reason'] === null) {
            $actual = CarbonImmutable::parse($result['clock_out_at']);
            $status = match (true) {
                $actual->lessThanOrEqualTo($target) => 'within',
                $warningAt === null => 'unconfigured',
                $actual->greaterThan($warningAt) => 'late',
                default => 'within',
            };
        }

        return $result + [
            'target_arrival_at' => $result['basis'] === 'AST' ? $target?->toISOString() : null,
            'warning_at' => $warningAt?->toISOString(),
            'overdue_minutes' => $overdueMinutes,
            'status' => $status, 'needs_attention' => in_array($status, ['late', 'pending_late'], true),
            'tolerance_minutes' => $tolerance,
        ];
    }

    /** @param Collection<int, object> $locations
     * @return array<string, mixed>
     */
    public function fromRow(object $row, Collection $locations): array
    {
        $service = $row->return_service_id === null ? null : (object) ['id' => $row->return_service_id, 'selection_snapshot' => $row->return_selection_snapshot];
        $dropoff = $row->dropoff_event_id === null ? null : (object) ['id' => $row->dropoff_event_id, 'recorded_at' => $row->dropoff_at];
        $clockOut = $row->clock_out_event_id === null ? null : (object) ['id' => $row->clock_out_event_id, 'recorded_at' => $row->clock_out_at, 'location_id' => $row->clock_out_location_id, 'location_snapshot' => $row->clock_out_snapshot];

        return $this->evaluate($row, $service, $dropoff, $clockOut, $locations, $row->clock_in_location_id === null ? null : (int) $row->clock_in_location_id);
    }

    /** @param array<string, mixed> $selection
     * @param  Collection<int, object>  $locations
     */
    private function plannedLocation(array $selection, Collection $locations, ?int $clockInLocationId): ?object
    {
        $origin = $selection['origin_type'] ?? null;
        if ($origin === 'MESS') {
            $location = $locations->get($selection['mess_location_id'] ?? null);

            return $location?->type === 'MESS' ? $location : null;
        }
        if ($origin === 'AST') {
            $sites = $locations->where('type', 'AST');

            return $sites->get($clockInLocationId) ?? ($sites->count() === 1 ? $sites->first() : null);
        }

        return null;
    }

    /** @param array<string, mixed> $selection */
    private function astMinutes(array $selection): ?int
    {
        $value = $selection['return_minutes'] ?? null;

        return (is_int($value) || (is_string($value) && ctype_digit($value))) && (int) $value >= 0
            ? (int) $value
            : null;
    }

    /** @return array<string, mixed> */
    private function decode(?string $value): array
    {
        $decoded = $value === null ? [] : json_decode($value, true, flags: JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }
}
