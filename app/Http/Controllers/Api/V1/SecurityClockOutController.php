<?php

namespace App\Http\Controllers\Api\V1;

use App\AuditRecorder;
use App\CloseAttendanceSession;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SecurityClockOutRequest;
use App\Models\Location;
use App\Models\User;
use App\Models\WorkSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SecurityClockOutController extends Controller
{
    public function show(): JsonResponse
    {
        $assignments = $this->astReturns()->join('work_sessions as s', 's.id', '=', 'a.work_session_id')
            ->whereNull('s.recognized_end_at')->orderBy('a.selected_at')->orderBy('a.id')
            ->get(['a.id', 'a.selected_at', 'a.selection_snapshot'])->map(function (object $assignment): array {
                $snapshot = json_decode($assignment->selection_snapshot, true, flags: JSON_THROW_ON_ERROR);

                return [
                    'id' => (string) $assignment->id,
                    'driver_name' => $snapshot['driver_name'],
                    'vehicle_model' => $snapshot['model'],
                    'plate_number' => $snapshot['plate_number'],
                    'assigned_at' => CarbonImmutable::parse($assignment->selected_at, 'UTC')->toISOString(),
                ];
            });
        $locations = Location::where('type', 'AST')->orderBy('name')->orderBy('id')->get(['id', 'name'])
            ->map(fn (Location $location): array => ['id' => (string) $location->id, 'name' => $location->name]);

        return $this->response(['assignments' => $assignments, 'locations' => $locations]);
    }

    public function store(SecurityClockOutRequest $request, CloseAttendanceSession $clockOut): JsonResponse
    {
        $assignmentId = (int) $request->validated('assignment_id');
        $locationId = (int) $request->validated('location_id');
        $key = strtolower($request->validated('idempotency_key'));
        $receivedAt = CarbonImmutable::now('UTC');

        try {
            [$event, $status] = DB::transaction(function () use ($request, $clockOut, $assignmentId, $locationId, $key, $receivedAt): array {
                $actor = User::lockForUpdate()->findOrFail($request->user()->id);
                abort_unless($actor->role === 'security' && $actor->is_active, 403, 'Akses tidak diizinkan.');

                $previous = DB::table('attendance_events')->where('idempotency_key', $key)->first();
                if ($previous) {
                    abort_unless(
                        (int) $previous->recorded_by_user_id === $actor->id && $previous->event_type === 'clock_out'
                        && $previous->actor_role === 'security' && $previous->location_source === 'master'
                        && (int) $previous->return_assignment_id === $assignmentId && (int) $previous->location_id === $locationId,
                        409, 'Permintaan Clock Out berbeda. Periksa antrean kembali.',
                    );

                    return [$previous, 200];
                }

                $session = $clockOut->lockOpenSession($this->astReturns()->where('a.id', $assignmentId), $receivedAt);
                $location = Location::where('type', 'AST')->sharedLock()->find($locationId);
                if (! $location) {
                    throw ValidationException::withMessages(['location_id' => 'Pilih lokasi AST yang terdaftar.']);
                }

                $rawSnapshot = DB::table('return_assignments')->where('id', $assignmentId)->value('selection_snapshot');
                $snapshot = is_string($rawSnapshot) ? (json_decode($rawSnapshot, true) ?? []) : [];

                $event = $clockOut->record($session, $assignmentId, $actor, [
                    'location_source' => 'master',
                    'location_id' => $location->id,
                    'location_name' => $location->name,
                    'location_type' => $location->type,
                    'latitude' => $location->latitude,
                    'longitude' => $location->longitude,
                ], $receivedAt, $key);

                AuditRecorder::record(
                    action: 'attendance.clock_out_security',
                    request: $request,
                    actor: $actor,
                    actorRole: 'security',
                    subjectType: WorkSession::class,
                    subjectId: $session->id,
                    afterValues: [
                        'driver_name' => $snapshot['driver_name'] ?? null,
                        'plate_number' => $snapshot['plate_number'] ?? null,
                        'vehicle_model' => $snapshot['model'] ?? null,
                        'service_date' => $session->service_date->toDateString(),
                        'location_name' => $location->name,
                        'location_type' => $location->type,
                        'duration_minutes' => $session->recognized_duration_minutes,
                    ],
                    occurredAt: $receivedAt,
                );

                return [$event, 201];
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Status Clock Out sudah berubah. Periksa antrean kembali.');
        }

        return $this->response($clockOut->receipt($event), $status);
    }

    private function astReturns(): Builder
    {
        return DB::table('return_assignments as a')->where('a.destination_type', 'AST')
            ->whereNull('a.passenger_id')->whereNull('a.superseded_at');
    }

    private function response(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status)->header('Cache-Control', 'no-store, private');
    }
}
