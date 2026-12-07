<?php

namespace App\Http\Controllers\Api\V1;

use App\CloseAttendanceSession;
use App\Geofence;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CheckUserClockOutLocationRequest;
use App\Http\Requests\Api\V1\MessClockOutRequest;
use App\Models\Location;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MessClockOutController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $passenger = $request->user()->passenger;
        $assignments = $passenger ? $this->openMessReturns($passenger->id)
            ->orderBy('a.selected_at')->orderBy('a.id')->get(['a.id', 'a.selection_snapshot'])
            ->map(function (object $assignment): array {
                $snapshot = json_decode($assignment->selection_snapshot, true, flags: JSON_THROW_ON_ERROR);

                return [
                    'id' => (string) $assignment->id,
                    'driver_name' => $snapshot['driver_name'],
                    'vehicle_brand' => $snapshot['brand'] ?? null,
                    'vehicle_model' => $snapshot['model'],
                    'plate_number' => $snapshot['plate_number'],
                ];
            }) : [];

        return $this->response(['profile_configured' => $passenger !== null, 'assignments' => $assignments]);
    }

    public function checkLocation(CheckUserClockOutLocationRequest $request, Geofence $geofence): JsonResponse
    {
        $passenger = $request->user()->passenger;
        abort_unless($passenger && $this->openMessReturns($passenger->id)->exists(), 409, 'Layanan pulang sudah berubah. Perbarui halaman.');

        $fix = $request->gpsFix();
        $validFor = $fix->validFor(CarbonImmutable::now('UTC'));
        $result = $geofence->check($fix->latitude, $fix->longitude, $fix->accuracy, Location::all());

        return $this->response($this->locationDetails($result) + ['valid_for_seconds' => $validFor]);
    }

    public function store(MessClockOutRequest $request, Geofence $geofence, CloseAttendanceSession $clockOut): JsonResponse
    {
        $fix = $request->gpsFix();
        $assignmentId = (int) $request->validated('assignment_id');
        $key = strtolower($request->validated('idempotency_key'));
        $receivedAt = CarbonImmutable::now('UTC');

        try {
            [$event, $status] = DB::transaction(function () use ($request, $geofence, $clockOut, $fix, $assignmentId, $key, $receivedAt): array {
                $actor = User::lockForUpdate()->findOrFail($request->user()->id);
                abort_unless($actor->role === 'user' && $actor->is_active, 403, 'Akses tidak diizinkan.');

                $previous = DB::table('attendance_events')->where('idempotency_key', $key)->first();
                if ($previous) {
                    abort_unless(
                        (int) $previous->recorded_by_user_id === $actor->id && $previous->event_type === 'clock_out'
                        && $previous->actor_role === 'user' && (int) $previous->return_assignment_id === $assignmentId
                        && $fix->matches($previous),
                        409, 'Permintaan Clock Out berbeda. Periksa status layanan.',
                    );

                    return [$previous, 200];
                }

                $passenger = $actor->passenger()->first();
                abort_unless($passenger, 422, 'Profil User belum diatur.');
                $assigned = $this->messReturns($passenger->id)->where('a.id', $assignmentId);
                $session = $clockOut->lockOpenSession($assigned, $receivedAt);

                $fix->validFor($receivedAt);
                $result = $geofence->check($fix->latitude, $fix->longitude, $fix->accuracy, Location::sharedLock()->get());
                if ($result['status'] !== 'inside') {
                    $message = match ($result['status']) {
                        'outside' => 'Di luar radius lokasi absensi.',
                        'uncertain' => 'Lokasi belum akurat. Coba lagi di tempat terbuka.',
                        'ambiguous' => 'Ada lokasi absensi dengan pin yang sama. Hubungi admin.',
                        default => 'Lokasi absensi belum diatur. Hubungi admin.',
                    };

                    throw new HttpResponseException(response()->json([
                        'message' => $message,
                        'errors' => ['location' => [$message]],
                        'data' => $this->locationDetails($result),
                    ], 422)->header('Cache-Control', 'no-store, private'));
                }

                $event = $clockOut->record($session, $assignmentId, $actor, $fix->evidence($result['location']), $receivedAt, $key);

                return [$event, 201];
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Status Clock Out sudah berubah. Periksa layanan kembali.');
        }

        return $this->response($clockOut->receipt($event), $status);
    }

    private function messReturns(int $passengerId): Builder
    {
        return DB::table('return_assignments as a')->where('a.passenger_id', $passengerId)
            ->where('a.destination_type', 'MESS')->whereNull('a.superseded_at');
    }

    private function openMessReturns(int $passengerId): Builder
    {
        return $this->messReturns($passengerId)->join('work_sessions as s', 's.id', '=', 'a.work_session_id')
            ->whereNull('s.recognized_end_at');
    }

    /**
     * @param  array{status: string, location: ?array<string, mixed>}  $result
     * @return array{status: string, location_name: ?string, nearest_location_name: ?string}
     */
    private function locationDetails(array $result): array
    {
        return [
            'status' => $result['status'],
            'location_name' => $result['status'] === 'inside' ? $result['location']['name'] : null,
            'nearest_location_name' => $result['status'] === 'outside' ? $result['location']['name'] : null,
        ];
    }

    private function response(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status)->header('Cache-Control', 'no-store, private');
    }
}
