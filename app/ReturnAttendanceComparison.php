<?php

namespace App;

use Carbon\CarbonImmutable;

class ReturnAttendanceComparison
{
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
            $value = $selection['return_minutes'] ?? null;
            if ((is_int($value) || (is_string($value) && ctype_digit($value))) && (int) $value >= 0) {
                $standard = (int) $value;
            }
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

    /** @param array<string, mixed> $policy
     * @return array<string, mixed>
     */
    public function evaluate(object $session, ?object $service, ?object $dropoff, ?object $clockOut, array $policy): array
    {
        $stored = $this->decode($session->calculation_snapshot ?? null);
        $result = $stored['return_comparison'] ?? $this->capture($service, $dropoff, $clockOut);
        $status = 'unavailable';
        $tolerance = null;
        if ($session->status === 'open') {
            $status = 'pending';
        } elseif ($session->status === 'cancelled') {
            $status = 'cancelled';
        } elseif ($result['reason'] === null) {
            $deviation = $result['deviation_minutes'];
            $tolerance = $deviation > 0 ? $policy['return_late_tolerance_minutes'] : null;
            $status = $deviation <= 0 ? 'within' : ($tolerance === null ? 'unconfigured' : ($deviation > $tolerance ? 'late' : 'within'));
        }

        return $result + [
            'status' => $status, 'needs_attention' => $status === 'late',
            'tolerance_minutes' => $tolerance,
            'late_tolerance_minutes' => $policy['return_late_tolerance_minutes'],
        ];
    }

    /** @param array<string, mixed> $policy
     * @return array<string, mixed>
     */
    public function fromRow(object $row, array $policy): array
    {
        $service = $row->return_service_id === null ? null : (object) ['id' => $row->return_service_id, 'selection_snapshot' => $row->return_selection_snapshot];
        $dropoff = $row->dropoff_event_id === null ? null : (object) ['id' => $row->dropoff_event_id, 'recorded_at' => $row->dropoff_at];
        $clockOut = $row->clock_out_event_id === null ? null : (object) ['id' => $row->clock_out_event_id, 'recorded_at' => $row->clock_out_at, 'location_id' => $row->clock_out_location_id, 'location_snapshot' => $row->clock_out_snapshot];

        return $this->evaluate($row, $service, $dropoff, $clockOut, $policy);
    }

    /** @return array<string, mixed> */
    private function decode(?string $value): array
    {
        $decoded = $value === null ? [] : json_decode($value, true, flags: JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : [];
    }
}
