<?php

namespace App\Http\Controllers\Api\V1;

use App\AttendanceCorrection;
use App\EarlyAttendance;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReviewEarlyAttendanceRequest;
use App\Http\Resources\Api\V1\EarlyAttendanceReviewResource;
use App\Models\AttendanceRevision;
use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminEarlyAttendanceController extends Controller
{
    public function store(ReviewEarlyAttendanceRequest $request, string $attendance, EarlyAttendance $early, AttendanceCorrection $correction): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $attendance, $early, $correction): array {
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && in_array($actor->role, ['ga', 'it'], true) && $actor->can('attendance.view') && $actor->can('attendance.review'), 403);
            $session = DB::table('work_sessions')->where('id', $attendance)->lockForUpdate()->first();
            abort_unless($session, 404, 'Absensi tidak ditemukan.');
            $submission = DB::table('early_attendance_requests')->where('work_session_id', $session->id)->lockForUpdate()->first();
            abort_unless($submission, 404, 'Pengajuan tidak ditemukan.');
            abort_unless($submission->status === 'pending' && hash_equals($early->revision($session, $submission), $request->validated('revision')), 409, 'Pengajuan atau absensi telah berubah. Muat ulang sebelum memutuskan.');
            abort_unless(in_array($session->status, ['open', 'completed'], true), 422, 'Absensi ini tidak dapat diproses.');
            $event = DB::table('attendance_events')->where('id', $submission->attendance_event_id)->where('work_session_id', $session->id)->where('event_type', 'clock_in')->first();
            $start = CarbonImmutable::parse($submission->requested_start_at, 'UTC');
            abort_unless($event && $start->equalTo(CarbonImmutable::parse($event->recorded_at, 'UTC')) && $session->standard_start_at !== null && $start->lessThan(CarbonImmutable::parse($session->standard_start_at, 'UTC')), 422, 'Bukti pengajuan tidak sesuai.');
            $approved = $request->validated('decision') === 'approved';
            $before = $correction->times($session);
            $after = $before;
            $now = CarbonImmutable::now('UTC');
            if ($approved) {
                $end = $session->recognized_end_at === null ? null : CarbonImmutable::parse($session->recognized_end_at, 'UTC');
                abort_if($end && $end->lessThan($start), 422, 'Waktu pulang mendahului waktu pengajuan. Koreksi absensi terlebih dahulu.');
                $minutes = $end === null ? null : (int) floor($start->diffInSeconds($end, false) / 60);
                $after = ['start_at' => $start->toISOString(), 'end_at' => $before['end_at'], 'duration_minutes' => $minutes];
                $number = (int) DB::table('attendance_revisions')->where('work_session_id', $session->id)->max('revision_number');
                AttendanceRevision::create([
                    'work_session_id' => $session->id, 'revised_by_user_id' => $actor->id, 'revision_number' => $number + 1,
                    'before_start_at' => $session->recognized_start_at, 'before_end_at' => $session->recognized_end_at, 'before_duration_minutes' => $session->recognized_duration_minutes,
                    'after_start_at' => $start, 'after_end_at' => $session->recognized_end_at, 'after_duration_minutes' => $minutes,
                    'notes' => $request->validated('notes'), 'revised_at' => $now,
                    'evidence' => ['source' => 'early_attendance_approval', 'early_attendance_request_id' => (string) $submission->id, 'attendance_event_ids' => [(string) $event->id], 'previous_lock_version' => (int) $session->lock_version],
                ]);
                DB::table('work_sessions')->where('id', $session->id)->update([
                    'recognized_start_at' => $start->format('Y-m-d H:i:s.u'), 'recognized_duration_minutes' => $minutes,
                    'lock_version' => (int) $session->lock_version + 1, 'updated_at' => $now,
                ]);
            } else {
                DB::table('work_sessions')->where('id', $session->id)->update(['lock_version' => (int) $session->lock_version + 1, 'updated_at' => $now]);
            }
            DB::table('early_attendance_requests')->where('id', $submission->id)->update([
                'status' => $request->validated('decision'), 'reviewed_by_user_id' => $actor->id, 'reviewed_at' => $now,
                'approved_start_at' => $approved ? $start->format('Y-m-d H:i:s.u') : null,
                'review_notes' => $request->validated('notes'), 'updated_at' => $now,
            ]);
            AuditLog::create([
                'actor_user_id' => $actor->id, 'actor_role' => $actor->role, 'action' => 'attendance.early_'.$request->validated('decision'),
                'subject_type' => 'early_attendance_request', 'subject_id' => $submission->id,
                'before_values' => ['status' => 'pending', 'recognized' => $before],
                'after_values' => ['status' => $request->validated('decision'), 'recognized' => $after, 'notes' => $request->validated('notes'), 'work_session_id' => (string) $session->id],
                'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'occurred_at' => $now,
            ]);

            return ['status' => $request->validated('decision'), 'recognized' => $after];
        }, 3);

        return (new EarlyAttendanceReviewResource($result))->response()->header('Cache-Control', 'no-store, private');
    }
}
