<?php

namespace App\Http\Controllers\Api\V1;

use App\AttendanceCorrection;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAttendanceCorrectionRequest;
use App\Http\Resources\Api\V1\AdminAttendanceCorrectionResource;
use App\Models\AttendanceRevision;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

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
            abort_unless($session->status === 'completed', 422, 'Koreksi hanya tersedia untuk absensi yang sudah selesai.');
            $start = CarbonImmutable::parse($request->validated('start_at'), 'UTC')->utc();
            $end = CarbonImmutable::parse($request->validated('end_at'), 'UTC')->utc();
            $minutes = (int) floor($start->diffInSeconds($end, false) / 60);
            $before = $correction->times($session);
            $after = ['start_at' => $start->toISOString(), 'end_at' => $end->toISOString(), 'duration_minutes' => $minutes];
            if ($before === $after) {
                return ['changed' => false, 'revision_number' => $number, 'recognized' => $before];
            }
            $events = DB::table('attendance_events')->where('work_session_id', $session->id)->orderBy('id')->pluck('id')->map(fn (int|string $id): string => (string) $id)->all();
            $revision = AttendanceRevision::create([
                'work_session_id' => $session->id, 'revised_by_user_id' => $actor->id, 'revision_number' => $number + 1,
                'before_start_at' => $session->recognized_start_at, 'before_end_at' => $session->recognized_end_at, 'before_duration_minutes' => $session->recognized_duration_minutes,
                'after_start_at' => $start, 'after_end_at' => $end, 'after_duration_minutes' => $minutes,
                'notes' => $request->validated('notes'), 'revised_at' => now('UTC'),
                'evidence' => ['source' => 'admin_correction', 'attendance_event_ids' => $events, 'timezone' => $session->timezone, 'previous_lock_version' => (int) $session->lock_version],
            ]);
            DB::table('work_sessions')->where('id', $session->id)->update([
                'recognized_start_at' => $start->format('Y-m-d H:i:s.u'), 'recognized_end_at' => $end->format('Y-m-d H:i:s.u'),
                'recognized_duration_minutes' => $minutes, 'lock_version' => (int) $session->lock_version + 1, 'updated_at' => now('UTC'),
            ]);
            AuditLog::create([
                'actor_user_id' => $actor->id, 'actor_role' => $actor->role, 'action' => 'attendance.corrected',
                'subject_type' => 'attendance_revision', 'subject_id' => $revision->id,
                'before_values' => ['work_session_id' => (string) $session->id, 'recognized' => $before],
                'after_values' => ['work_session_id' => (string) $session->id, 'revision_number' => $number + 1, 'recognized' => $after, 'notes' => $revision->notes],
                'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'occurred_at' => now('UTC'),
            ]);

            return ['changed' => true, 'revision_number' => $number + 1, 'recognized' => $after];
        }, 3);

        return (new AdminAttendanceCorrectionResource($result))->response()->setStatusCode($result['changed'] ? 201 : 200)->header('Cache-Control', 'no-store, private');
    }
}
