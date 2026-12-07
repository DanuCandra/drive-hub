<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListAdminAuditLogRequest;
use App\Http\Resources\Api\V1\AdminAuditLogResource;
use App\Models\AuditLog;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class AdminAuditLogController extends Controller
{
    public function index(ListAdminAuditLogRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $query = AuditLog::query()
            ->select(['id', 'actor_user_id', 'actor_role', 'action', 'subject_type', 'subject_id', 'occurred_at'])
            ->with('actor:id,name,nik');
        $total = AuditLog::query()->count();

        if (isset($filters['date_from'])) {
            $query->where('occurred_at', '>=', $this->utcDay($filters['date_from'])->format('Y-m-d H:i:s'));
        }
        if (isset($filters['date_to'])) {
            $query->where('occurred_at', '<', $this->utcDay($filters['date_to'])->addDay()->format('Y-m-d H:i:s'));
        }
        if (isset($filters['category'])) {
            $query->whereIn('action', array_keys(array_filter(AuditLog::ACTIONS, fn (array $action): bool => $action[0] === $filters['category'])));
        }
        $keyword = trim($filters['q'] ?? '');
        if ($keyword !== '') {
            $term = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $keyword).'%';
            $actions = array_keys(array_filter(AuditLog::ACTIONS, fn (array $action): bool => Str::contains($action[1], $keyword, ignoreCase: true)));
            $query->where(function (Builder $search) use ($term, $actions): void {
                $search->whereHas('actor', function (Builder $actor) use ($term): void {
                    $actor->whereRaw("name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("nik LIKE ? ESCAPE '!'", [$term]);
                })->orWhereIn('action', $actions);
            });
        }

        $page = $query->orderByDesc('occurred_at')->orderByDesc('id')->paginate((int) ($filters['per_page'] ?? 10));

        return response()->json([
            'data' => AdminAuditLogResource::collection($page->getCollection())->resolve($request),
            'meta' => ['total' => $page->total(), 'unfiltered_total' => $total],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, string $audit): JsonResponse
    {
        Gate::authorize('audit.view');
        $log = AuditLog::query()->with('actor:id,name,nik')->findOrFail($audit);

        return (new AdminAuditLogResource($log))->withChanges()->response()->header('Cache-Control', 'no-store, private');
    }

    private function utcDay(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, 'Asia/Jakarta')->startOfDay()->utc();
    }
}
