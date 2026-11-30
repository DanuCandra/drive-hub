<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveDriverRequest;
use App\Http\Resources\Api\V1\DriverMasterResource;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DriverMasterController extends Controller
{
    /** @return Builder<Driver> */
    private function query(): Builder
    {
        return Driver::query()->join('users', 'users.id', '=', 'drivers.user_id')->leftJoin('vehicles', 'vehicles.id', '=', 'drivers.default_vehicle_id')->where('users.role', 'driver')->select('drivers.*')
            ->with(['user:id,nik,name', 'defaultVehicle:id,plate_number,brand,model', 'defaultForPassengers' => fn (HasMany $query): HasMany => $query->whereHas('user', fn (Builder $user): Builder => $user->where('role', 'user'))->with('user:id,nik,name')]);
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('master.drivers.view'), 403, 'Akses tidak diizinkan.');
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'in:10,15,25,50,100'], 'sort' => ['nullable', 'in:name,nik,plate_number'], 'direction' => ['nullable', 'in:asc,desc']]);
        $query = $this->query();
        $total = (clone $query)->count();
        if (isset($filters['q']) && $filters['q'] !== '') {
            $term = $this->term($filters['q']);
            $query->where(function (Builder $search) use ($term): void {
                $search->whereRaw("users.name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("users.nik LIKE ? ESCAPE '!'", [$term])->orWhereRaw("vehicles.plate_number LIKE ? ESCAPE '!'", [$term])
                    ->orWhereHas('defaultForPassengers.user', fn (Builder $user): Builder => $user->where('role', 'user')->whereRaw("users.name LIKE ? ESCAPE '!'", [$term]));
            });
        }
        $sort = match ($filters['sort'] ?? 'name') {
            'nik' => 'users.nik','plate_number' => 'vehicles.plate_number',default => 'users.name'
        };

        return DriverMasterResource::collection($query->orderBy($sort, $filters['direction'] ?? 'asc')->orderBy('drivers.id')->paginate($filters['per_page'] ?? 10))
            ->additional(['meta' => ['unfiltered_total' => $total]])->response()->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, string $driver): JsonResponse
    {
        abort_unless($request->user()->can('master.drivers.view'), 403, 'Akses tidak diizinkan.');

        return (new DriverMasterResource($this->query()->where('drivers.id', $driver)->firstOrFail()))->response()->header('Cache-Control', 'no-store, private');
    }

    public function options(Request $request, string $type): JsonResponse
    {
        abort_unless($request->user()->can('master.drivers.create') || $request->user()->can('master.drivers.edit'), 403, 'Akses tidak diizinkan.');
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = $type === 'accounts' ? User::query()->where('role', 'driver')->whereDoesntHave('driver') : Vehicle::query();
        if (isset($filters['q']) && $filters['q'] !== '') {
            $term = $this->term($filters['q']);
            $query->where(function (Builder $search) use ($term, $type): void {
                if ($type === 'accounts') {
                    $search->whereRaw("name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("nik LIKE ? ESCAPE '!'", [$term]);
                } else {
                    $search->whereRaw("plate_number LIKE ? ESCAPE '!'", [$term])->orWhereRaw("brand LIKE ? ESCAPE '!'", [$term])->orWhereRaw("model LIKE ? ESCAPE '!'", [$term]);
                }
            });
        }
        $page = $query->orderBy($type === 'accounts' ? 'name' : 'plate_number')->orderBy('id')->paginate(20);

        return response()->json(['data' => $page->getCollection()->map(fn (User|Vehicle $item): array => ['id' => (string) $item->id, 'text' => $item instanceof User ? $item->name.' · '.$item->nik : $item->plate_number.' · '.$item->brand.' '.$item->model])->values()->all(), 'meta' => ['has_more' => $page->hasMorePages()]])->header('Cache-Control', 'no-store, private');
    }

    public function store(SaveDriverRequest $request): JsonResponse
    {
        return $this->save($request, null)->response()->setStatusCode(201)->header('Cache-Control', 'no-store, private');
    }

    public function update(SaveDriverRequest $request, string $driver): JsonResponse
    {
        return $this->save($request, $driver)->response()->header('Cache-Control', 'no-store, private');
    }

    private function save(SaveDriverRequest $request, ?string $id): DriverMasterResource
    {
        try {
            $record = DB::transaction(function () use ($request, $id): Driver {
                $this->authorizeMutation($request, $id ? 'edit' : 'create');
                $userId = $id ? Driver::findOrFail($id)->user_id : $request->validated('user_id');
                $account = User::lockForUpdate()->findOrFail($userId);
                if ($account->role !== 'driver') {
                    throw ValidationException::withMessages(['user_id' => 'Pilih akun dengan role Driver.']);
                }
                $record = $id ? Driver::lockForUpdate()->findOrFail($id) : new Driver(['user_id' => $account->id]);
                if ($id) {
                    $this->checkRevision($request, $record);
                }
                $vehicleId = $request->validated('default_vehicle_id');
                if ($vehicleId !== null && ! Vehicle::whereKey($vehicleId)->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['default_vehicle_id' => 'Kendaraan tidak tersedia.']);
                }
                $before = $id ? $record->only(['user_id', 'default_vehicle_id']) : null;
                $record->fill(['default_vehicle_id' => $vehicleId])->save();
                $this->audit($request, $record, $id ? 'updated' : 'created', $before, $record->only(['user_id', 'default_vehicle_id']));

                return $record;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            abort(409, 'Akun ini sudah memiliki profil Driver. Muat ulang data.');
        }

        return new DriverMasterResource($this->query()->where('drivers.id', $record->id)->firstOrFail());
    }

    public function destroy(Request $request, string $driver): Response
    {
        abort_unless($request->user()->can('master.drivers.delete'), 403, 'Akses tidak diizinkan.');
        $request->validate(['revision' => ['required', 'string', 'size:64']]);
        try {
            DB::transaction(function () use ($request, $driver): void {
                $this->authorizeMutation($request, 'delete');
                $record = Driver::lockForUpdate()->findOrFail($driver);
                $this->checkRevision($request, $record);
                $before = $record->only(['user_id', 'default_vehicle_id']);
                $record->delete();
                $this->audit($request, $record, 'deleted', $before, null);
            }, 3);
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '19'], true)) {
                abort(409, 'Driver masih terhubung ke User atau riwayat operasional. Sesuaikan relasinya terlebih dahulu.');
            }throw $exception;
        }

        return response()->noContent();
    }

    private function authorizeMutation(Request $request, string $action): void
    {
        $actor = User::findOrFail($request->user()->id);
        abort_unless($actor->role === $request->user()->role && $actor->can('master.drivers.'.$action), 403, 'Akses tidak diizinkan.');
    }

    private function checkRevision(Request $request, Driver $driver): void
    {
        abort_unless(hash_equals(DriverMasterResource::revision($driver), (string) $request->input('revision')), 409, 'Driver telah berubah. Tutup formulir lalu muat ulang data.');
    }

    private function term(string $value): string
    {
        return '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $value).'%';
    }

    /** @param array{user_id:int,default_vehicle_id:int|null}|null $before
     * @param array{user_id:int,default_vehicle_id:int|null}|null $after */
    private function audit(Request $request, Driver $driver, string $action, ?array $before, ?array $after): void
    {
        AuditLog::create(['actor_user_id' => $request->user()->id, 'actor_role' => $request->user()->role, 'action' => 'master.drivers.'.$action, 'subject_type' => Driver::class, 'subject_id' => $driver->id, 'before_values' => $before, 'after_values' => $after, 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'occurred_at' => now()]);
    }
}
