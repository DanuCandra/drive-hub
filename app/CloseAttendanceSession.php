<?php

namespace App;

use App\Models\User;
use App\Models\WorkSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class CloseAttendanceSession
{
    /** Call within the same transaction that records Clock Out. */
    public function lockOpenSession(Builder $authorizedAssignment, CarbonImmutable $recordedAt): WorkSession
    {
        $assignment = $authorizedAssignment->first(['a.work_session_id', 'a.selected_at']);
        abort_unless($assignment, 409, 'Layanan pulang sudah berubah.');

        $session = WorkSession::whereNull('recognized_end_at')->lockForUpdate()->find($assignment->work_session_id);
        abort_unless($session && $authorizedAssignment->exists(), 409, 'Layanan pulang sudah berubah atau selesai.');
        abort_if(
            $recordedAt->lt($session->recognized_start_at) || $recordedAt->lt(CarbonImmutable::parse($assignment->selected_at, 'UTC')),
            409, 'Waktu sesi kerja sudah berubah. Coba lagi.',
        );

        return $session;
    }

    /** @param array<string, mixed> $locationEvidence */
    public function record(WorkSession $session, int $assignmentId, User $actor, array $locationEvidence, CarbonImmutable $recordedAt, string $key): object
    {
        $timestamp = $recordedAt->format('Y-m-d H:i:s.u');
        $record = [
            'work_session_id' => $session->id,
            'return_assignment_id' => $assignmentId,
            'recorded_by_user_id' => $actor->id,
            'actor_role' => $actor->role,
            'event_type' => 'clock_out',
            'recorded_at' => $timestamp,
            'received_at' => $timestamp,
            'idempotency_key' => $key,
            'created_at' => $timestamp,
        ] + $locationEvidence;
        DB::table('attendance_events')->insert($record);
        $session->update([
            'recognized_end_at' => $recordedAt,
            'recognized_duration_minutes' => intdiv((int) $session->recognized_start_at->diffInMicroseconds($recordedAt), 60_000_000),
            'lock_version' => $session->lock_version + 1,
        ]);

        return (object) $record;
    }

    /** @return array{assignment_id: string, clock_out_at: string, location_name: string} */
    public function receipt(object $event): array
    {
        return [
            'assignment_id' => (string) $event->return_assignment_id,
            'clock_out_at' => CarbonImmutable::parse($event->recorded_at, 'UTC')->toISOString(),
            'location_name' => $event->location_name,
        ];
    }
}
