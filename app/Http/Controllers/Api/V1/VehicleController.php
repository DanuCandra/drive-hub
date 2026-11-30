<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveVehicleRequest;
use App\Http\Resources\Api\V1\VehicleResource;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class VehicleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('master.vehicles.view'), 403, 'Akses tidak diizinkan.');
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'in:10,15,25,50,100'], 'sort' => ['nullable', 'in:plate_number,brand,model'], 'direction' => ['nullable', 'in:asc,desc']]);
        $query = Vehicle::query();
        $total = (clone $query)->count();
        if (isset($filters['q']) && $filters['q'] !== '') {
            $term = '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $filters['q']).'%';
            $query->where(function (Builder $search) use ($term): void {
                $search->whereRaw("plate_number LIKE ? ESCAPE '!'", [$term])->orWhereRaw("brand LIKE ? ESCAPE '!'", [$term])->orWhereRaw("model LIKE ? ESCAPE '!'", [$term]);
            });
        }

        return VehicleResource::collection($query->orderBy($filters['sort'] ?? 'plate_number', $filters['direction'] ?? 'asc')->orderBy('id')->paginate($filters['per_page'] ?? 10))
            ->additional(['meta' => ['unfiltered_total' => $total]])->response()->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, string $vehicle): JsonResponse
    {
        abort_unless($request->user()->can('master.vehicles.view'), 403, 'Akses tidak diizinkan.');

        return (new VehicleResource(Vehicle::findOrFail($vehicle)))->response()->header('Cache-Control', 'no-store, private');
    }

    public function store(SaveVehicleRequest $request): JsonResponse
    {
        return $this->save($request, null)->response()->setStatusCode(201)->header('Cache-Control', 'no-store, private');
    }

    public function update(SaveVehicleRequest $request, string $vehicle): JsonResponse
    {
        return $this->save($request, $vehicle)->response()->header('Cache-Control', 'no-store, private');
    }

    private function save(SaveVehicleRequest $request, ?string $id): VehicleResource
    {
        try {
            $vehicle = DB::transaction(function () use ($request, $id): Vehicle {
                $this->authorizeMutation($request, $id ? 'edit' : 'create');
                $vehicle = $id ? Vehicle::lockForUpdate()->findOrFail($id) : new Vehicle;
                if ($id) {
                    $this->checkRevision($request, $vehicle);
                }
                $before = $id ? $vehicle->only(['plate_number', 'brand', 'model']) : null;
                $vehicle->fill($request->safe()->only(['plate_number', 'brand', 'model']))->save();
                $this->audit($request, $vehicle, $id ? 'updated' : 'created', $before, $vehicle->only(['plate_number', 'brand', 'model']));

                return $vehicle;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            abort(409, 'Plat nomor sudah digunakan. Muat ulang data kendaraan.');
        }

        return new VehicleResource($vehicle);
    }

    public function destroy(Request $request, string $vehicle): Response
    {
        abort_unless($request->user()->can('master.vehicles.delete'), 403, 'Akses tidak diizinkan.');
        $request->validate(['revision' => ['required', 'string', 'size:64']]);
        try {
            DB::transaction(function () use ($request, $vehicle): void {
                $this->authorizeMutation($request, 'delete');
                $record = Vehicle::lockForUpdate()->findOrFail($vehicle);
                $this->checkRevision($request, $record);
                $before = $record->only(['plate_number', 'brand', 'model']);
                $record->delete();
                $this->audit($request, $record, 'deleted', $before, null);
            }, 3);
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '19'], true)) {
                abort(409, 'Kendaraan masih terhubung ke Driver atau riwayat operasional. Sesuaikan relasinya terlebih dahulu.');
            }
            throw $exception;
        }

        return response()->noContent();
    }

    private function authorizeMutation(Request $request, string $action): void
    {
        $actor = User::findOrFail($request->user()->id);
        abort_unless($actor->role === $request->user()->role && $actor->can('master.vehicles.'.$action), 403, 'Akses tidak diizinkan.');
    }

    private function checkRevision(Request $request, Vehicle $vehicle): void
    {
        abort_unless(hash_equals(VehicleResource::revision($vehicle), (string) $request->input('revision')), 409, 'Kendaraan telah berubah. Tutup formulir lalu muat ulang data.');
    }

    /** @param array{plate_number:string,brand:string,model:string}|null $before
     * @param array{plate_number:string,brand:string,model:string}|null $after */
    private function audit(Request $request, Vehicle $vehicle, string $action, ?array $before, ?array $after): void
    {
        AuditLog::create(['actor_user_id' => $request->user()->id, 'actor_role' => $request->user()->role, 'action' => 'master.vehicles.'.$action, 'subject_type' => Vehicle::class, 'subject_id' => $vehicle->id, 'before_values' => $before, 'after_values' => $after, 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'occurred_at' => now()]);
    }
}
