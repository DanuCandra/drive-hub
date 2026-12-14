<?php

namespace App\Http\Controllers\Api\V1;

use App\AttendanceCorrection;
use App\AuditRecorder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAttendanceCorrectionRequest;
use App\Http\Resources\Api\V1\AdminAttendanceCorrectionResource;
use App\Models\AttendanceRevision;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminAttendanceCorrectionController extends Controller
{
    public function store(StoreAttendanceCorrectionRequest $request, string $attendance, AttendanceCorrection $correction): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $attendance, $correction): array {
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && in_array($actor->role, ['ga', 'it'], true) && $actor->can('attendance.view') && $actor->can('attendance.edit'), 403);
            $session = DB::table('work_sessions')->where('id', $attendance)->lockForUpdate()->first();
            abort_unless($session, 404, 'Absensi tidak ditemukan.');
            $number = (int) DB::table('attendance_revisions')->where('work_session_id', $session->id)->max('revision_number');
            abort_unless(hash_equals($correction->revision($session, $number), $request->validated('revision')), 409, 'Absensi telah berubah. Muat ulang sebelum menyimpan koreksi.');
            $start = CarbonImmutable::parse($request->validated('start_at') ?? $session->recognized_start_at, 'UTC');
            $endValue = $request->validated('end_at') ?? $session->recognized_end_at;
            $end = $endValue === null ? null : CarbonImmutable::parse($endValue, 'UTC');
            $now = CarbonImmutable::now('UTC');
            if ($start->gt($now)) {
                throw ValidationException::withMessages(['start_at' => 'Waktu Clock In tidak boleh melebihi waktu sekarang.']);
            }
            if ($end && ($end->lt($start) || $end->gt($now))) {
                throw ValidationException::withMessages(['end_at' => 'Waktu Clock Out harus berada antara Clock In dan waktu sekarang.']);
            }
            $minutes = $end === null ? null : intdiv((int) $start->diffInMicroseconds($end), 60_000_000);
            $before = $correction->times($session);
            $after = ['start_at' => $start->toISOString(), 'end_at' => $end?->toISOString(), 'duration_minutes' => $minutes];
            if ($before === $after) {
                return ['changed' => false, 'revision_number' => $number, 'recognized' => $before];
            }
            $revision = AttendanceRevision::create([
                'work_session_id' => $session->id, 'revised_by_user_id' => $actor->id, 'revision_number' => $number + 1,
                'before_start_at' => $session->recognized_start_at, 'before_end_at' => $session->recognized_end_at,
                'after_start_at' => $start, 'after_end_at' => $end, 'reason' => trim($request->validated('reason')), 'revised_at' => $now,
            ]);
            DB::table('work_sessions')->where('id', $session->id)->update([
                'recognized_start_at' => $start->format('Y-m-d H:i:s.u'), 'recognized_end_at' => $end?->format('Y-m-d H:i:s.u'),
                'recognized_duration_minutes' => $minutes, 'lock_version' => (int) $session->lock_version + 1, 'updated_at' => $now->format('Y-m-d H:i:s.u'),
            ]);
            $driver = DB::table('drivers as d')
                ->join('users as u', 'u.id', '=', 'd.user_id')
                ->where('d.id', $session->driver_id)
                ->first(['u.name', 'u.nik']);

            AuditRecorder::record(
                action: 'attendance.corrected',
                request: $request,
                actor: $actor,
                actorRole: $actor->role,
                subjectType: 'attendance_revision',
                subjectId: $revision->id,
                beforeValues: ['work_session_id' => (string) $session->id, 'recognized' => $before],
                afterValues: [
                    'work_session_id' => (string) $session->id,
                    'driver_name' => $driver?->name,
                    'driver_nik' => $driver?->nik,
                    'service_date' => substr((string) $session->service_date, 0, 10),
                    'revision_number' => $number + 1,
                    'recognized' => $after,
                    'reason' => $revision->reason,
                ],
                occurredAt: $now,
            );

            return ['changed' => true, 'revision_number' => $number + 1, 'recognized' => $after];
        }, 3);

        return (new AdminAttendanceCorrectionResource($result))->response()->setStatusCode($result['changed'] ? 201 : 200)->header('Cache-Control', 'no-store, private');
    }
}
