<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveLocationRequest;
use App\Http\Resources\Api\V1\LocationResource;
use App\Models\AuditLog;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LocationController extends Controller
{
    private const AUDIT_FIELDS = ['code', 'name', 'type', 'latitude', 'longitude', 'radius_meters', 'clock_in_time', 'clock_in_window_minutes', 'return_late_tolerance_minutes', 'timezone'];

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('master.locations.view'), 403, 'Akses tidak diizinkan.');
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'in:10,15,25,50,100'], 'type' => ['nullable', 'in:AST,MESS'], 'sort' => ['nullable', 'in:code,name,type,radius_meters,clock_in_time'], 'direction' => ['nullable', 'in:asc,desc']]);
        $query = Location::query();
        $total = (clone $query)->count();
        if (isset($filters['type'])) {
            $query->where('type', $filters['type']);
        }
        if (isset($filters['q']) && $filters['q'] !== '') {
            $term = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $filters['q']).'%';
            $query->where(function (Builder $search) use ($term): void {
                $search->whereRaw("code LIKE ? ESCAPE '!'", [$term])->orWhereRaw("name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("type LIKE ? ESCAPE '!'", [$term]);
            });
        }

        return LocationResource::collection($query->orderBy($filters['sort'] ?? 'name', $filters['direction'] ?? 'asc')->orderBy('id')->paginate($filters['per_page'] ?? 10))
            ->additional(['meta' => ['unfiltered_total' => $total]])->response()->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, string $location): JsonResponse
    {
        abort_unless($request->user()->can('master.locations.view'), 403, 'Akses tidak diizinkan.');

        return (new LocationResource(Location::findOrFail($location)))->response()->header('Cache-Control', 'no-store, private');
    }

    public function store(SaveLocationRequest $request): JsonResponse
    {
        return $this->save($request, null)->response()->setStatusCode(201)->header('Cache-Control', 'no-store, private');
    }

    public function update(SaveLocationRequest $request, string $location): JsonResponse
    {
        return $this->save($request, $location)->response()->header('Cache-Control', 'no-store, private');
    }

    private function save(SaveLocationRequest $request, ?string $id): LocationResource
    {
        try {
            $location = DB::transaction(function () use ($request, $id): Location {
                $this->authorizeMutation($request, $id ? 'edit' : 'create');
                $location = $id ? Location::lockForUpdate()->findOrFail($id) : new Location;
                if ($id) {
                    $this->checkRevision($request, $location);
                }
                if ($id && $request->validated('type') !== 'MESS' && $location->passengers()->exists()) {
                    throw ValidationException::withMessages(['type' => 'Lokasi ini masih digunakan sebagai MESS User. Sesuaikan User terlebih dahulu.']);
                }
                $before = $id ? $location->only(self::AUDIT_FIELDS) : null;
                $location->fill($request->safe()->only(['code', 'name', 'type', 'latitude', 'longitude', 'radius_meters', 'clock_in_window_minutes', 'return_late_tolerance_minutes']));
                $location->clock_in_time = $request->validated('clock_in_time').':00';
                if (! $id) {
                    $location->timezone = 'Asia/Jakarta';
                    $location->created_by_user_id = $request->user()->id;
                }
                $location->save();
                $this->audit($request, $location, $id ? 'updated' : 'created', $before, $location->only(self::AUDIT_FIELDS));

                return $location;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            abort(409, 'Kode lokasi sudah digunakan. Muat ulang data lokasi.');
        }

        return new LocationResource($location);
    }

    public function destroy(Request $request, string $location): Response
    {
        abort_unless($request->user()->can('master.locations.delete'), 403, 'Akses tidak diizinkan.');
        $request->validate(['revision' => ['required', 'string', 'size:64']]);
        try {
            DB::transaction(function () use ($request, $location): void {
                $this->authorizeMutation($request, 'delete');
                $record = Location::lockForUpdate()->findOrFail($location);
                $this->checkRevision($request, $record);
                $before = $record->only(self::AUDIT_FIELDS);
                $record->delete();
                $this->audit($request, $record, 'deleted', $before, null);
            }, 3);
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '19'], true)) {
                abort(409, 'Lokasi masih digunakan oleh User, standar waktu, atau riwayat operasional. Sesuaikan relasinya terlebih dahulu.');
            }
            throw $exception;
        }

        return response()->noContent();
    }

    private function authorizeMutation(Request $request, string $action): void
    {
        $actor = User::findOrFail($request->user()->id);
        abort_unless($actor->role === $request->user()->role && $actor->can('master.locations.'.$action), 403, 'Akses tidak diizinkan.');
    }

    private function checkRevision(Request $request, Location $location): void
    {
        abort_unless(hash_equals(LocationResource::revision($location), (string) $request->input('revision')), 409, 'Lokasi telah berubah. Muat ulang sebelum menyimpan.');
    }

    /** @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after */
    private function audit(Request $request, Location $location, string $action, ?array $before, ?array $after): void
    {
        AuditLog::create(['actor_user_id' => $request->user()->id, 'actor_role' => $request->user()->role, 'action' => 'master.locations.'.$action, 'subject_type' => Location::class, 'subject_id' => $location->id, 'before_values' => $before, 'after_values' => $after, 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'occurred_at' => now()]);
    }
}
