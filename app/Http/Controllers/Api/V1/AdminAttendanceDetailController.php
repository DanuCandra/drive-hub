<?php

namespace App\Http\Controllers\Api\V1;

use App\AttendanceCorrection;
use App\AttendanceDetail;
use App\EarlyAttendance;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AdminAttendanceDetailResource;
use App\ReturnAttendanceReview;
use App\ReturnServiceGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminAttendanceDetailController extends Controller
{
    public function __invoke(Request $request, string $attendance, AttendanceDetail $detail, ReturnAttendanceReview $reviews, AttendanceCorrection $correction, EarlyAttendance $early, ReturnServiceGate $gate): JsonResponse
    {
        abort_unless($request->user()->can('attendance.view'), 403, 'Akses tidak diizinkan.');
        $session = DB::table('work_sessions as w')->join('drivers as d', 'd.id', '=', 'w.driver_id')
            ->join('users as u', 'u.id', '=', 'd.user_id')->where('w.id', $attendance)
            ->select(['w.*', 'u.name as driver_name', 'u.nik as driver_nik'])->first();
        abort_unless($session, 404, 'Absensi tidak ditemukan.');

        $record = $detail->load($session);
        $submission = $record['early_submission'];
        $hasReviewPermission = $request->user()->can('attendance.review');
        $canReview = $hasReviewPermission && $session->status === 'completed';
        $departure = $hasReviewPermission ? $gate->departureAwaitingBoarding($session) : null;

        return (new AdminAttendanceDetailResource($record + [
            'boarding_exception_actions' => [
                'service_id' => $departure ? (string) $departure->id : null,
                'revision' => $departure ? $gate->exceptionRevision($session, $departure) : null,
            ],
            'early_actions' => [
                'can_review' => $submission?->status === 'pending' && in_array($session->status, ['open', 'completed'], true) && $hasReviewPermission,
                'revision' => $submission ? $early->revision($session, $submission) : null,
            ],
            'correction_actions' => [
                'can_edit' => $request->user()->can('attendance.edit') && $session->status === 'completed',
                'revision' => $correction->revision($session, (int) ($record['revisions']->first()?->revision_number ?? 0)),
            ],
            'review_actions' => [
                'revision' => $reviews->revision($session, $record['return_assessment'], $record['reviews']->first()),
                'can_accept' => $canReview && $record['return_comparison']['needs_attention'],
                'can_reopen' => $canReview && $record['return_comparison']['reviewed'],
            ],
        ]))->response()->header('Cache-Control', 'no-store, private');
    }
}
