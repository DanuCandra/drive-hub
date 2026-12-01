<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreAttendanceReviewRequest;
use App\Http\Resources\Api\V1\AdminAttendanceReviewResource;
use App\Models\AttendanceReview;
use App\Models\AuditLog;
use App\Models\User;
use App\ReturnAttendanceComparison;
use App\ReturnAttendancePolicy;
use App\ReturnAttendanceReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminAttendanceReviewController extends Controller
{
    public function store(StoreAttendanceReviewRequest $request, string $attendance, ReturnAttendanceComparison $comparison, ReturnAttendancePolicy $policy, ReturnAttendanceReview $reviews): JsonResponse
    {
        $id = DB::transaction(function () use ($request, $attendance, $comparison, $policy, $reviews): int {
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->is_active && in_array($actor->role, ['ga', 'it'], true) && $actor->can('attendance.view') && $actor->can('attendance.review'), 403);
            $limits = $policy->values(DB::table('attendance_policies')->where('code', 'DEFAULT')->lockForUpdate()->first());
            $session = DB::table('work_sessions')->where('id', $attendance)->lockForUpdate()->first();
            abort_unless($session, 404, 'Absensi tidak ditemukan.');
            $service = DB::table('work_session_services')->where('work_session_id', $session->id)->where('phase', 'return')->first();
            $dropoff = $service === null ? null : DB::table('service_events')->where('work_session_service_id', $service->id)->where('event_type', 'user_dropped_off')->first();
            $clockOut = DB::table('attendance_events')->where('work_session_id', $session->id)->where('event_type', 'clock_out')->first();
            $assessment = $comparison->evaluate($session, $service, $dropoff, $clockOut, $limits);
            $latest = $reviews->query()->where('r.work_session_id', $session->id)->first();
            abort_unless(hash_equals($reviews->revision($session, $assessment, $latest), $request->validated('revision')), 409, 'Data pemeriksaan telah berubah. Muat ulang sebelum menyimpan.');
            $current = $reviews->decorate($assessment, $latest);
            $accept = $request->validated('action') === 'accepted_as_reasonable';
            abort_unless($session->status === 'completed' && ($accept ? $current['needs_attention'] : $current['reviewed']), 422, 'Tidak ada selisih yang dapat diperiksa untuk keputusan ini.');
            $review = AttendanceReview::create([
                'work_session_id' => $session->id, 'reviewed_by_user_id' => $actor->id,
                'action' => $request->validated('action'), 'previous_status' => $current['reviewed'] ? 'reviewed' : 'needs_review',
                'new_status' => $accept ? 'reviewed' : 'needs_review', 'notes' => $request->validated('notes'),
                'comparison_snapshot' => $assessment, 'reviewed_at' => now('UTC'),
            ]);
            DB::table('work_sessions')->where('id', $session->id)->update(['lock_version' => (int) $session->lock_version + 1, 'updated_at' => now('UTC')]);
            AuditLog::create([
                'actor_user_id' => $actor->id, 'actor_role' => $actor->role, 'action' => 'attendance.return.'.$review->action,
                'subject_type' => 'attendance_review', 'subject_id' => $review->id,
                'before_values' => ['work_session_id' => (string) $session->id, 'reviewed' => $current['reviewed']],
                'after_values' => ['work_session_id' => (string) $session->id, 'reviewed' => $accept, 'notes' => $review->notes, 'comparison' => $assessment],
                'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'occurred_at' => now('UTC'),
            ]);

            return (int) $review->id;
        }, 3);

        return (new AdminAttendanceReviewResource($reviews->query()->where('r.id', $id)->firstOrFail()))->response()->setStatusCode(201)->header('Cache-Control', 'no-store, private');
    }
}
