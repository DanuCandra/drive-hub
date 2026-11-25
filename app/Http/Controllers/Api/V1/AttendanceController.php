<?php

namespace App\Http\Controllers\Api\V1;

use App\AttendanceEngine;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\AttendanceMutationRequest;
use App\Http\Resources\Api\V1\AttendanceServiceResource;
use App\Http\Resources\Api\V1\AttendanceSessionResource;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AttendanceController extends Controller
{
    public function __construct(private AttendanceEngine $engine) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'per_page' => ['nullable', 'integer', 'between:1,100'], 'page' => ['nullable', 'integer', 'min:1'],
            'month' => ['nullable', 'date_format:Y-m'], 'status' => ['nullable', 'in:pending,completed,needs_review'],
        ]);
        $query = $this->engine->query($request->user());
        if (! empty($filters['month'])) {
            $from = CarbonImmutable::parse($filters['month'].'-01', 'Asia/Jakarta');
            $query->where('service_date', '>=', $from->toDateString())
                ->where('service_date', '<', $from->addMonth()->toDateString());
        }
        if (($filters['status'] ?? null) === 'needs_review') {
            $query->where('review_status', 'needs_review');
        } elseif (! empty($filters['status'])) {
            $query->where('status', $filters['status'] === 'completed' ? '=' : '!=', 'completed');
        }

        return AttendanceSessionResource::collection($query->orderByDesc('service_date')->orderByDesc('id')->paginate($filters['per_page'] ?? 20));
    }

    public function show(Request $request, string $session): AttendanceSessionResource
    {
        return new AttendanceSessionResource($this->engine->query($request->user())->findOrFail($session));
    }

    public function store(AttendanceMutationRequest $request): JsonResponse
    {
        $session = $this->engine->create($request->user(), $request->validated());

        return (new AttendanceSessionResource($session))->response()->setStatusCode($session->wasRecentlyCreated ? 201 : 200);
    }

    public function selectService(AttendanceMutationRequest $request, string $session, string $phase): AttendanceSessionResource
    {
        return new AttendanceSessionResource($this->engine->selectService($request->user(), (int) $session, $phase, $request->validated()));
    }

    public function services(Request $request): AnonymousResourceCollection
    {
        $query = $this->engine->servicesForUser($request->user());
        $filters = $request->validate([
            'per_page' => ['nullable', 'integer', 'between:1,100'], 'page' => ['nullable', 'integer', 'min:1'],
            'scope' => ['nullable', 'in:current,all'], 'month' => ['nullable', 'date_format:Y-m'],
            'status' => ['nullable', 'in:pending,confirmed'],
        ]);
        $today = CarbonImmutable::now('Asia/Jakarta')->toDateString();
        if (($filters['scope'] ?? null) === 'current') {
            $query->where(function (Builder $visible) use ($today): void {
                $visible->whereHas('workSession', fn (Builder $session) => $session->whereDate('service_date', $today))
                    ->orWhere(fn (Builder $pending) => $pending->whereDoesntHave('confirmations')
                        ->whereHas('workSession', fn (Builder $session) => $session->where('status', '!=', 'completed')->where('review_status', '!=', 'verified')));
            });
        }
        if (! empty($filters['month'])) {
            $from = CarbonImmutable::parse($filters['month'].'-01', 'Asia/Jakarta');
            $query->whereHas('workSession', fn (Builder $session) => $session->where('service_date', '>=', $from->toDateString())
                ->where('service_date', '<', $from->addMonth()->toDateString()));
        }
        if (! empty($filters['status'])) {
            $filters['status'] === 'confirmed' ? $query->has('confirmations') : $query->doesntHave('confirmations');
        }

        return AttendanceServiceResource::collection($query->withExists('confirmations')->orderBy('confirmations_exists')
            ->orderByDesc('work_session_id')->orderBy('phase')->paginate($filters['per_page'] ?? 20))->additional(['service_date' => $today]);
    }

    public function service(Request $request, string $service): AttendanceServiceResource
    {
        return new AttendanceServiceResource($this->engine->servicesForUser($request->user())->findOrFail($service));
    }

    public function confirm(AttendanceMutationRequest $request, string $service): JsonResponse
    {
        $confirmation = $this->engine->confirm($request->user(), (int) $service, $request->validated());
        $projection = $this->engine->servicesForUser($request->user())->findOrFail($service);

        return (new AttendanceServiceResource($projection))->response()->setStatusCode($confirmation->wasRecentlyCreated ? 201 : 200);
    }

    public function addNote(AttendanceMutationRequest $request, string $session): AttendanceSessionResource
    {
        return new AttendanceSessionResource($this->engine->addNote($request->user(), (int) $session, $request->validated()));
    }

    public function revise(AttendanceMutationRequest $request, string $session): AttendanceSessionResource
    {
        return new AttendanceSessionResource($this->engine->revise($request->user(), (int) $session, $request->validated()));
    }

    public function review(AttendanceMutationRequest $request, string $session): AttendanceSessionResource
    {
        return new AttendanceSessionResource($this->engine->review($request->user(), (int) $session, $request->validated()));
    }
}
