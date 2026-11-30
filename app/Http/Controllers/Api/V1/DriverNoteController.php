<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreDriverNoteRequest;
use App\Http\Resources\Api\V1\DriverNoteResource;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class DriverNoteController extends Controller
{
    public function __invoke(StoreDriverNoteRequest $request, string $session): JsonResponse
    {
        $input = $request->validated();
        try {
            $result = DB::transaction(function () use ($request, $session, $input): array {
                $actor = User::lockForUpdate()->findOrFail($request->user()->id);
                abort_unless($actor->is_active && $actor->role === 'driver', 403);
                $driver = Driver::where('user_id', $actor->id)->lockForUpdate()->first();
                abort_unless($driver, 404, 'Sesi absensi tidak ditemukan.');
                $work = DB::table('work_sessions')->where('id', $session)->where('driver_id', $driver->id)->lockForUpdate()->first();
                abort_unless($work, 404, 'Sesi absensi tidak ditemukan.');
                $previous = DB::table('attendance_notes')->where('idempotency_key', $input['idempotency_key'])->first();
                if ($previous) {
                    abort_unless((int) $previous->work_session_id === (int) $work->id && (int) $previous->author_user_id === $actor->id && $previous->phase === $input['phase'] && $previous->body === $input['body'], 409, 'Permintaan catatan berbeda. Perbarui layanan.');

                    return $this->projection($previous, true);
                }
                abort_unless(in_array($work->status, ['open', 'completed'], true) && DB::table('attendance_events')->where('work_session_id', $work->id)->where('event_type', 'clock_in')->exists(), 409, 'Sesi absensi tidak tersedia untuk catatan.');
                $service = DB::table('work_session_services')->where('work_session_id', $work->id)->where('phase', $input['phase'])->first();
                abort_unless($service && DB::table('service_events')->where('work_session_service_id', $service->id)->where('event_type', 'drive_in')->exists(), 409, 'Drive In layanan belum tercatat.');
                $createdAt = CarbonImmutable::now('UTC');
                $noteId = DB::table('attendance_notes')->insertGetId([
                    'work_session_id' => $work->id, 'author_user_id' => $actor->id, 'phase' => $input['phase'], 'body' => $input['body'],
                    'idempotency_key' => $input['idempotency_key'], 'created_at' => $createdAt->format('Y-m-d H:i:s.u'),
                ]);
                AuditLog::create([
                    'actor_user_id' => $actor->id, 'actor_role' => $actor->role, 'action' => 'attendance.note.created',
                    'subject_type' => 'App\\Models\\AttendanceNote', 'subject_id' => $noteId,
                    'after_values' => ['work_session_id' => $work->id, 'phase' => $input['phase'], 'body' => $input['body']],
                    'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'occurred_at' => $createdAt,
                ]);

                return $this->projection(DB::table('attendance_notes')->find($noteId), false);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Catatan sudah diproses. Perbarui layanan.');
        }

        return (new DriverNoteResource($result))->response()->setStatusCode($result['replayed'] ? 200 : 201)->header('Cache-Control', 'no-store, private');
    }

    /** @return array<string, mixed> */
    private function projection(object $note, bool $replayed): array
    {
        return ['id' => (string) $note->id, 'phase' => $note->phase, 'body' => $note->body, 'created_at' => CarbonImmutable::parse($note->created_at, 'UTC')->toISOString(), 'replayed' => $replayed];
    }
}
