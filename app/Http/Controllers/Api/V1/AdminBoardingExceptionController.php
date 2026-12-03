<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AuthorizeBoardingExceptionRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\ReturnServiceGate;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AdminBoardingExceptionController extends Controller
{
    public function store(AuthorizeBoardingExceptionRequest $request, string $attendance, ReturnServiceGate $gate): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $attendance, $gate): array {
            $actor = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_unless($actor->can('attendance.view') && $actor->can('attendance.review'), 403);
            $session = DB::table('work_sessions')->where('id', $attendance)->lockForUpdate()->first();
            abort_unless($session, 404, 'Absensi tidak ditemukan.');
            $departure = $gate->departureAwaitingBoarding($session);
            abort_unless($departure && hash_equals($gate->exceptionRevision($session, $departure), $request->validated('revision')), 409, 'Status Berangkat sudah berubah. Muat ulang sebelum mengesahkan.');

            $now = CarbonImmutable::now('UTC');
            $timestamp = $now->format('Y-m-d H:i:s.u');
            $reason = $request->validated('reason');
            $id = DB::table('boarding_exceptions')->insertGetId([
                'work_session_service_id' => $departure->id, 'approved_by_user_id' => $actor->id,
                'reason' => $reason, 'approved_at' => $timestamp,
            ]);
            DB::table('work_sessions')->where('id', $session->id)->update([
                'lock_version' => (int) $session->lock_version + 1, 'updated_at' => $timestamp,
            ]);
            $approval = ['id' => (string) $id, 'approved_by' => $actor->name, 'reason' => $reason, 'approved_at' => $now->toISOString()];
            AuditLog::create([
                'actor_user_id' => $actor->id, 'actor_role' => $actor->role,
                'action' => 'service.departure.boarding_exception_authorized',
                'subject_type' => 'App\Models\WorkSessionService', 'subject_id' => $departure->id,
                'after_values' => $approval + ['work_session_id' => (string) $session->id],
                'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'occurred_at' => $now,
            ]);

            return $approval;
        }, 3);

        return response()->json(['data' => $result], 201)->header('Cache-Control', 'no-store, private');
    }
}
