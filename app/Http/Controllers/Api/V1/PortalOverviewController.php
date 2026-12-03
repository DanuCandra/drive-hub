<?php

namespace App\Http\Controllers\Api\V1;

use App\ClockOutGate;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AccountProfileResource;
use App\Http\Resources\Api\V1\PortalOverviewResource;
use App\ReturnServiceGate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PortalOverviewController extends Controller
{
    public function __invoke(Request $request, ReturnServiceGate $gate, ClockOutGate $clockOut): JsonResponse
    {
        $actor = $request->user();
        $today = now('Asia/Jakarta')->toDateString();
        $actor->load($actor->role === 'driver'
            ? ['driver.defaultVehicle', 'driver.defaultForPassengers.user', 'driver.defaultForPassengers.messLocation']
            : ['passenger.messLocation', 'passenger.defaultDriver.user', 'passenger.defaultDriver.defaultVehicle']);
        $session = null;
        $services = collect();
        $attendance = null;
        if ($actor->role === 'driver' && $actor->driver) {
            $sessions = DB::table('work_sessions')->where('driver_id', $actor->driver->id);
            $session = (clone $sessions)->where('status', 'open')->orderBy('service_date')->orderBy('id')->first()
                ?? (clone $sessions)->where('service_date', $today)->where('status', 'completed')->first();
            if ($session) {
                $events = DB::table('attendance_events')->where('work_session_id', $session->id)->get()->keyBy('event_type');
                $early = DB::table('early_attendance_requests')->where('work_session_id', $session->id)->value('status');
                $attendance = [
                    'id' => (string) $session->id,
                    'service_date' => substr($session->service_date, 0, 10),
                    'status' => $session->status,
                    'clock_in_at' => $this->timestamp($events->get('clock_in')?->recorded_at),
                    'clock_out_at' => $this->timestamp($events->get('clock_out')?->recorded_at),
                    'clock_in_evidence' => $this->attendanceEvidence($events->get('clock_in')),
                    'clock_out_evidence' => $this->attendanceEvidence($events->get('clock_out')),
                    'start_at' => $this->timestamp($session->recognized_start_at),
                    'end_at' => $this->timestamp($session->recognized_end_at),
                    'duration_minutes' => $session->recognized_duration_minutes === null ? null : (int) $session->recognized_duration_minutes,
                    'early_status' => $early,
                    'can_start_return' => $gate->canStart($session),
                    'can_clock_out' => $clockOut->canClose($session),
                ];
                $services = $this->services()->where('s.work_session_id', $session->id)->get();
            }
        } elseif ($actor->role === 'user' && $actor->passenger) {
            $services = $this->services()->where('s.passenger_id', $actor->passenger->id)
                ->where('w.status', '!=', 'cancelled')
                ->where(fn (Builder $query): Builder => $query->where('w.status', 'open')->orWhere('w.service_date', $today))
                ->orderBy('w.service_date')->orderBy('s.id')->get();
        }
        $events = DB::table('service_events')->whereIn('work_session_service_id', $services->pluck('id'))
            ->get(['work_session_service_id', 'event_type', 'recorded_at'])->groupBy('work_session_service_id');
        $attendanceEvents = DB::table('attendance_events')->whereIn('work_session_id', $services->pluck('work_session_id'))->get(['work_session_id', 'event_type'])->groupBy('work_session_id');
        $notes = $actor->role === 'driver' && $session ? DB::table('attendance_notes')->where('work_session_id', $session->id)->orderBy('created_at')->orderBy('id')->get()->groupBy('phase') : collect();
        $projection = $services->map(function (object $service) use ($events, $attendanceEvents, $actor, $notes): array {
            $snapshot = $service->selection_snapshot === null ? [] : json_decode($service->selection_snapshot, true, flags: JSON_THROW_ON_ERROR);
            $evidence = $events->get($service->id, collect())->keyBy('event_type');

            return [
                'id' => (string) $service->id,
                'phase' => $service->phase,
                'service_date' => substr($service->service_date, 0, 10),
                'user_name' => $snapshot['user_name'] ?? $service->user_name,
                'driver_name' => $service->driver_name,
                'plate_number' => $snapshot['plate_number'] ?? $service->plate_number,
                'origin_type' => $service->origin_type,
                'pickup_at' => $this->timestamp($service->expected_pickup_at),
                'planned_departure_at' => $snapshot['expected_departure_at'] ?? null,
                'drive_in_at' => $this->timestamp($evidence->get('drive_in')?->recorded_at),
                'boarded_at' => $this->timestamp($evidence->get('user_boarded')?->recorded_at),
                'boarding_exception_approved_at' => $this->timestamp($service->boarding_exception_approved_at),
                'can_confirm_boarding' => $actor->role === 'user' && $service->phase === 'departure' && $service->session_status === 'open'
                    && $evidence->has('drive_in') && ! $evidence->has('user_boarded') && $service->boarding_exception_approved_at === null
                    && CarbonImmutable::parse($evidence->get('drive_in')->recorded_at, 'UTC')->lessThanOrEqualTo(now('UTC'))
                    && $attendanceEvents->get($service->work_session_id, collect())->contains('event_type', 'clock_in')
                    && ! $attendanceEvents->get($service->work_session_id, collect())->contains('event_type', 'clock_out'),
                'dropped_off_at' => $this->timestamp($evidence->get('user_dropped_off')?->recorded_at),
                'can_confirm_dropoff' => $actor->role === 'user' && $service->phase === 'return' && $service->session_status === 'open'
                    && $evidence->has('drive_in') && ! $evidence->has('user_dropped_off')
                    && CarbonImmutable::parse($evidence->get('drive_in')->recorded_at, 'UTC')->lessThanOrEqualTo(now('UTC'))
                    && $attendanceEvents->get($service->work_session_id, collect())->contains('event_type', 'clock_in')
                    && ! $attendanceEvents->get($service->work_session_id, collect())->contains('event_type', 'clock_out'),
                ...($actor->role === 'driver' ? [
                    'notes' => $notes->get($service->phase, collect())->map(fn (object $note): array => ['id' => (string) $note->id, 'phase' => $note->phase, 'body' => $note->body, 'created_at' => $this->timestamp($note->created_at)])->values()->all(),
                    'can_add_note' => in_array($service->session_status, ['open', 'completed'], true) && $evidence->has('drive_in') && $attendanceEvents->get($service->work_session_id, collect())->contains('event_type', 'clock_in'),
                ] : []),
            ];
        })->values()->all();
        if ($actor->role === 'user') {
            $projection = collect($projection)->sortBy(fn (array $service): int => ($service['boarded_at'] ?? $service['boarding_exception_approved_at'] ?? $service['dropped_off_at']) === null ? 0 : 1)->values()->all();
        }

        return (new PortalOverviewResource([
            'service_date' => $today,
            'profile' => new AccountProfileResource($actor),
            'attendance' => $attendance,
            'services' => $projection,
            'actions_available' => false,
        ]))->response()->header('Cache-Control', 'no-store, private');
    }

    private function services(): Builder
    {
        return DB::table('work_session_services as s')
            ->join('work_sessions as w', 'w.id', '=', 's.work_session_id')
            ->join('passengers as p', 'p.id', '=', 's.passenger_id')
            ->join('users as u', 'u.id', '=', 'p.user_id')
            ->join('drivers as d', 'd.id', '=', 'w.driver_id')
            ->join('users as driver', 'driver.id', '=', 'd.user_id')
            ->join('vehicles as v', 'v.id', '=', 's.vehicle_id')
            ->leftJoin('boarding_exceptions as approval', 'approval.work_session_service_id', '=', 's.id')
            ->select(['s.id', 's.work_session_id', 's.phase', 's.origin_type', 's.selection_snapshot', 's.expected_pickup_at', 'w.service_date', 'w.status as session_status', 'u.name as user_name', 'driver.name as driver_name', 'v.plate_number', 'approval.approved_at as boarding_exception_approved_at']);
    }

    /** @return array<string, mixed>|null */
    private function attendanceEvidence(?object $event): ?array
    {
        if ($event === null) {
            return null;
        }

        $snapshot = $event->location_snapshot === null ? [] : json_decode($event->location_snapshot, true, flags: JSON_THROW_ON_ERROR);

        return [
            'recorded_at' => $this->timestamp($event->recorded_at),
            'location_name' => $snapshot['location']['name'] ?? $snapshot['name'] ?? null,
            'latitude' => (float) $event->latitude,
            'longitude' => (float) $event->longitude,
            'accuracy_meters' => (float) $event->accuracy_meters,
            'location_captured_at' => $this->timestamp($event->location_captured_at),
        ];
    }

    private function timestamp(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, 'UTC')->toISOString();
    }
}
