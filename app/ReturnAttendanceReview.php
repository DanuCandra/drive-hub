<?php

namespace App;

use App\Http\Resources\Api\V1\AdminAttendanceReviewResource;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReturnAttendanceReview
{
    public function query(): Builder
    {
        return DB::table('attendance_reviews as r')->leftJoin('users as u', 'u.id', '=', 'r.reviewed_by_user_id')
            ->whereNotNull('r.comparison_snapshot')->whereIn('r.action', ['accepted_as_reasonable', 'reopened'])
            ->select(['r.*', 'u.name as author_name'])->orderByDesc('r.id');
    }

    /** @param Collection<int, object> $sessions */
    public function decorateRows(Collection $sessions, ReturnAttendanceComparison $comparison): void
    {
        if ($sessions->isEmpty()) {
            return;
        }

        $locations = $comparison->locations();
        $latestIds = DB::table('attendance_reviews')->whereIn('work_session_id', $sessions->pluck('id'))
            ->whereNotNull('comparison_snapshot')->whereIn('action', ['accepted_as_reasonable', 'reopened'])
            ->selectRaw('MAX(id)')->groupBy('work_session_id');
        $latest = $this->query()->whereIn('r.id', $latestIds)->get()->keyBy('work_session_id');
        foreach ($sessions as $session) {
            $session->return_comparison = $this->decorate($comparison->fromRow($session, $locations), $latest->get($session->id));
        }
    }

    /** @param array<string, mixed> $comparison
     * @return array<string, mixed>
     */
    public function decorate(array $comparison, ?object $latest): array
    {
        $snapshot = $latest === null ? null : json_decode($latest->comparison_snapshot, true, flags: JSON_THROW_ON_ERROR);
        $matches = $snapshot !== null && $this->basis($snapshot) === $this->basis($comparison);
        $reviewed = $matches && $latest->action === 'accepted_as_reasonable';

        return array_replace($comparison, [
            'needs_attention' => $comparison['needs_attention'] && ! $reviewed,
            'reviewed' => $reviewed,
            'review' => $matches ? (new AdminAttendanceReviewResource($latest))->resolve() : null,
        ]);
    }

    /** @param array<string, mixed> $comparison */
    public function revision(object $session, array $comparison, ?object $latest): string
    {
        return hash_hmac('sha256', json_encode([
            'id' => (string) $session->id, 'version' => (int) $session->lock_version,
            'comparison' => $comparison, 'latest_review_id' => $latest === null ? null : (string) $latest->id,
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }

    /**
     * Decisions apply to the same recorded journey, independently of later tolerance changes.
     *
     * @param  array<string, mixed>  $comparison
     * @return array<string, mixed>
     */
    private function basis(array $comparison): array
    {
        $keys = ['return_service_id', 'dropoff_event_id', 'clock_out_event_id', 'dropoff_at', 'clock_out_at', 'destination_name', 'destination_type', 'basis', 'actual_minutes', 'standard_minutes', 'deviation_minutes', 'reason'];

        return array_combine($keys, array_map(fn (string $key): mixed => $comparison[$key] ?? null, $keys));
    }
}
