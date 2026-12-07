<?php

namespace App\Http\Controllers\Api\V1;

use App\Geofence;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ClockInRequest;
use App\Models\Location;
use App\Models\User;
use App\Models\WorkSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ClockInController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $driver = $request->user()->driver;
        $session = $driver?->workSessions()->whereNull('recognized_end_at')->first();
        $completed = $session ? null : $driver?->workSessions()->whereNotNull('recognized_end_at')
            ->orderByDesc('recognized_end_at')->orderByDesc('id')->first();

        return $this->response([
            'profile_configured' => $driver !== null,
            'session' => $session ? $this->session($session) + [
                'elapsed_seconds' => max(0, (int) $session->recognized_start_at->diffInSeconds(CarbonImmutable::now('UTC'))),
                'return_started' => DB::table('return_assignments')->where('work_session_id', $session->id)->whereNull('superseded_at')->exists(),
            ] : null,
            'completed_session' => $completed ? [
                'id' => (string) $completed->id,
                'service_date' => $completed->service_date->toDateString(),
                'clock_in_at' => $completed->recognized_start_at->toISOString(),
                'clock_out_at' => $completed->recognized_end_at->toISOString(),
                'duration_minutes' => $completed->recognized_duration_minutes,
            ] : null,
        ]);
    }

    public function checkLocation(ClockInRequest $request, Geofence $geofence): JsonResponse
    {
        abort_unless($request->user()->driver()->exists(), 422, 'Profil Driver belum diatur.');
        $fix = $request->gpsFix();
        $checkedAt = CarbonImmutable::now('UTC');
        $validFor = $fix->validFor($checkedAt);
        $result = $geofence->check($fix->latitude, $fix->longitude, $fix->accuracy, Location::all());

        return $this->response([
            'status' => $result['status'],
            'location_name' => $result['status'] === 'inside' ? $result['location']['name'] : null,
            'nearest_location_name' => $result['status'] === 'outside' ? $result['location']['name'] : null,
            'valid_for_seconds' => $validFor,
        ]);
    }

    public function store(ClockInRequest $request, Geofence $geofence): JsonResponse
    {
        $fix = $request->gpsFix();
        $receivedAt = CarbonImmutable::now('UTC');
        $key = strtolower($request->validated('idempotency_key'));
        try {
            [$session, $replayed] = DB::transaction(function () use ($request, $geofence, $fix, $receivedAt, $key): array {
                $actor = User::lockForUpdate()->findOrFail($request->user()->id);
                abort_unless($actor->role === 'driver' && $actor->is_active, 403, 'Akses tidak diizinkan.');

                $previous = DB::table('attendance_events')->where('idempotency_key', $key)->first();
                if ($previous) {
                    abort_unless(
                        (int) $previous->recorded_by_user_id === $actor->id
                        && $previous->event_type === 'clock_in'
                        && $fix->matches($previous),
                        409, 'Permintaan Clock In berbeda. Periksa status absensi kembali.',
                    );

                    return [WorkSession::findOrFail($previous->work_session_id), true];
                }

                $driver = $actor->driver()->lockForUpdate()->first();
                abort_unless($driver, 422, 'Profil Driver belum diatur.');
                abort_if($driver->workSessions()->whereNull('recognized_end_at')->exists(), 409, 'Sesi sebelumnya masih aktif.');

                $fix->validFor($receivedAt);
                $result = $geofence->check($fix->latitude, $fix->longitude, $fix->accuracy, Location::sharedLock()->get());
                if ($result['status'] !== 'inside') {
                    $message = match ($result['status']) {
                        'outside' => 'Di luar radius lokasi absensi.',
                        'uncertain' => 'Lokasi belum akurat. Coba lagi di tempat terbuka.',
                        'ambiguous' => 'Ada lokasi absensi dengan pin yang sama. Hubungi admin.',
                        default => 'Lokasi absensi belum diatur.',
                    };

                    throw new HttpResponseException(response()->json([
                        'message' => $message,
                        'errors' => ['location' => [$message]],
                        'data' => ['nearest_location_name' => $result['status'] === 'outside' ? $result['location']['name'] : null],
                    ], 422)->header('Cache-Control', 'no-store, private'));
                }

                $timestamp = $receivedAt->format('Y-m-d H:i:s.u');
                $session = $driver->workSessions()->create([
                    'service_date' => $receivedAt->setTimezone('Asia/Jakarta')->toDateString(),
                    'recognized_start_at' => $receivedAt,
                ]);
                DB::table('attendance_events')->insert([
                    'work_session_id' => $session->id,
                    'recorded_by_user_id' => $actor->id,
                    'actor_role' => 'driver',
                    'event_type' => 'clock_in',
                    'recorded_at' => $timestamp,
                    'received_at' => $timestamp,
                    'idempotency_key' => $key,
                    'created_at' => $timestamp,
                ] + $fix->evidence($result['location']));

                return [$session, false];
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Status Clock In sudah berubah. Periksa kembali.');
        }

        return $this->response($this->session($session), $replayed ? 200 : 201);
    }

    /** @return array{id: string, clock_in_at: string, location_name: ?string, active: bool} */
    private function session(WorkSession $session): array
    {
        $event = DB::table('attendance_events')->where('work_session_id', $session->id)->where('event_type', 'clock_in')->first(['location_name', 'recorded_at']);
        $timestamp = $event ? CarbonImmutable::parse($event->recorded_at, 'UTC') : $session->recognized_start_at;

        return [
            'id' => (string) $session->id,
            'clock_in_at' => $timestamp->toISOString(),
            'location_name' => $event?->location_name,
            'active' => $session->recognized_end_at === null,
        ];
    }

    private function response(array $data, int $status = 200): JsonResponse
    {
        return response()->json(['data' => $data], $status)->header('Cache-Control', 'no-store, private');
    }
}
