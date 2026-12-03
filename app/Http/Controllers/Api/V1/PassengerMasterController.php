<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SavePassengerRequest;
use App\Http\Resources\Api\V1\PassengerMasterResource;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\User;
use App\PassengerStandardSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PassengerMasterController extends Controller
{
    public function __construct(private readonly PassengerStandardSettings $standards) {}

    /** @return Builder<Passenger> */
    private function query(Request $request): Builder
    {
        $query = Passenger::query()->whereHas('user', fn (Builder $user): Builder => $user->where('role', 'user'))->with(['user:id,nik,name', 'defaultDriver.user:id,nik,name', 'messLocation:id,name,type']);
        if ($request->user()->can('master.standards.view')) {
            $query->with('serviceStandard:id,passenger_id,outbound_minutes,return_minutes');
        }

        return $query;
    }

    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('master.passengers.view'), 403, 'Akses tidak diizinkan.');
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'in:10,15,25,50,100'], 'sort' => ['nullable', 'in:name,nik'], 'direction' => ['nullable', 'in:asc,desc']]);
        $query = $this->query($request);
        $total = (clone $query)->count();
        if (isset($filters['q']) && $filters['q'] !== '') {
            $term = $this->term($filters['q']);
            $query->where(function (Builder $search) use ($term): void {
                $search->whereHas('user', fn (Builder $u): Builder => $u->whereRaw("name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("nik LIKE ? ESCAPE '!'", [$term]))->orWhereHas('defaultDriver.user', fn (Builder $u): Builder => $u->whereRaw("name LIKE ? ESCAPE '!'", [$term]))->orWhereHas('messLocation', fn (Builder $l): Builder => $l->whereRaw("name LIKE ? ESCAPE '!'", [$term]));
            });
        }
        $sort = $filters['sort'] ?? 'name';

        return PassengerMasterResource::collection($query->orderBy(User::select($sort)->whereColumn('users.id', 'passengers.user_id'), $filters['direction'] ?? 'asc')->orderBy('passengers.id')->paginate($filters['per_page'] ?? 10))->additional(['meta' => ['unfiltered_total' => $total]])->response()->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, string $passenger): JsonResponse
    {
        abort_unless($request->user()->can('master.passengers.view'), 403, 'Akses tidak diizinkan.');

        return (new PassengerMasterResource($this->query($request)->where('passengers.id', $passenger)->firstOrFail()))->response()->header('Cache-Control', 'no-store, private');
    }

    public function options(Request $request, string $type): JsonResponse
    {
        abort_unless($request->user()->can('master.passengers.create') || $request->user()->can('master.passengers.edit'), 403, 'Akses tidak diizinkan.');
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = match ($type) {
            'accounts' => User::where('role', 'user')->whereDoesntHave('passenger'), 'drivers' => Driver::whereHas('user', fn (Builder $u): Builder => $u->where('role', 'driver'))->with('user:id,name,nik'), default => Location::where('type', 'MESS')
        };
        if (isset($filters['q']) && $filters['q'] !== '') {
            $term = $this->term($filters['q']);
            if ($type === 'drivers') {
                $query->whereHas('user', fn (Builder $u): Builder => $u->where(fn (Builder $s): Builder => $s->whereRaw("name LIKE ? ESCAPE '!'", [$term])->orWhereRaw("nik LIKE ? ESCAPE '!'", [$term])));
            } else {
                $query->where(fn (Builder $s): Builder => $s->whereRaw("name LIKE ? ESCAPE '!'", [$term])->orWhereRaw(($type === 'accounts' ? 'nik' : 'code')." LIKE ? ESCAPE '!'", [$term]));
            }
        }
        $page = $query->orderBy($type === 'drivers' ? 'id' : 'name')->paginate(20);

        return response()->json(['data' => $page->getCollection()->map(fn (User|Driver|Location $item): array => ['id' => (string) $item->id, 'text' => $item instanceof Driver ? $item->user->name.' - '.$item->user->nik : ($item instanceof User ? $item->name.' - '.$item->nik : $item->name)])->values()->all(), 'meta' => ['has_more' => $page->hasMorePages()]])->header('Cache-Control', 'no-store, private');
    }

    public function store(SavePassengerRequest $request): JsonResponse
    {
        return $this->save($request, null)->response()->setStatusCode(201)->header('Cache-Control', 'no-store, private');
    }

    public function update(SavePassengerRequest $request, string $passenger): JsonResponse
    {
        return $this->save($request, $passenger)->response()->header('Cache-Control', 'no-store, private');
    }

    private function save(SavePassengerRequest $request, ?string $id): PassengerMasterResource
    {
        try {
            $record = DB::transaction(function () use ($request, $id): Passenger {
                $actor = $this->authorizeMutation($request, $id ? 'edit' : 'create');
                $durations = $request->input('default_origin_type') === 'AST'
                    ? $request->safe()->only(PassengerStandardSettings::FIELDS)
                    : [];
                if ($durations !== []) {
                    abort_unless($actor->can('master.passengers.view') && $actor->can('master.standards.view'), 403, 'Akses tidak diizinkan.');
                }
                $userId = $id ? Passenger::findOrFail($id)->user_id : $request->validated('user_id');
                $account = User::lockForUpdate()->findOrFail($userId);
                if ($account->role !== 'user') {
                    throw ValidationException::withMessages(['user_id' => 'Pilih akun dengan role User.']);
                }
                $record = $id ? Passenger::lockForUpdate()->findOrFail($id) : new Passenger(['user_id' => $account->id]);
                if ($id) {
                    $this->checkRevision($request, $record);
                }
                $messId = $request->validated('mess_location_id');
                if ($messId !== null && ! Location::whereKey($messId)->where('type', 'MESS')->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['mess_location_id' => 'Pilih lokasi MESS yang tersedia.']);
                }
                $driverId = $request->validated('default_driver_id');
                if ($driverId !== null && ! Driver::whereKey($driverId)->whereHas('user', fn (Builder $u): Builder => $u->where('role', 'driver'))->lockForUpdate()->first()) {
                    throw ValidationException::withMessages(['default_driver_id' => 'Driver tidak tersedia.']);
                }
                $fields = ['user_id', 'default_driver_id', 'default_origin_type', 'mess_location_id', 'pickup_time'];
                $before = $id ? $record->only($fields) : null;
                $originChanged = $id !== null && $record->default_origin_type !== $request->validated('default_origin_type');
                $standard = $id !== null && ($originChanged || $durations !== [])
                    ? $record->serviceStandard()->lockForUpdate()->first()
                    : null;
                if ($id !== null && $durations !== []) {
                    abort_unless(hash_equals(PassengerStandardSettings::revision($record, $standard), $request->validated('standard_revision', '')), 409, 'Standar waktu telah berubah. Tutup formulir lalu muat ulang data.');
                }
                if ($originChanged && $standard) {
                    abort_unless($actor->can('master.standards.delete'), 403, 'Izin menghapus standar waktu diperlukan untuk mengganti asal kendaraan.');
                    AuditLog::create([
                        'actor_user_id' => $request->user()->id,
                        'actor_role' => $request->user()->role,
                        'action' => 'master.standards.deleted',
                        'subject_type' => $standard::class,
                        'subject_id' => $standard->id,
                        'before_values' => $standard->only(['passenger_id', 'outbound_minutes', 'return_minutes']),
                        'after_values' => null,
                        'ip_address' => $request->ip(),
                        'user_agent' => $request->userAgent(),
                        'occurred_at' => now(),
                    ]);
                    $standard->delete();
                    $standard = null;
                }
                $record->fill($request->safe()->only(['default_driver_id', 'default_origin_type', 'mess_location_id']));
                $record->pickup_time = $request->validated('pickup_time') === null ? null : $request->validated('pickup_time').':00';
                $record->save();
                $this->audit($request, $record, $id ? 'updated' : 'created', $before, $record->only($fields));
                if ($durations !== []) {
                    $this->standards->save($request, $actor, $record, $standard, $durations);
                }

                return $record;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            abort(409, 'Akun ini sudah memiliki profil User. Muat ulang data.');
        }

        return new PassengerMasterResource($this->query($request)->where('passengers.id', $record->id)->firstOrFail());
    }

    public function destroy(Request $request, string $passenger): Response
    {
        abort_unless($request->user()->can('master.passengers.delete'), 403, 'Akses tidak diizinkan.');
        $request->validate(['revision' => ['required', 'string', 'size:64']]);
        try {
            DB::transaction(function () use ($request, $passenger): void {
                $this->authorizeMutation($request, 'delete');
                $record = Passenger::lockForUpdate()->findOrFail($passenger);
                $this->checkRevision($request, $record);
                $before = $record->only(['user_id', 'default_driver_id', 'default_origin_type', 'mess_location_id', 'pickup_time']);
                $record->delete();
                $this->audit($request, $record, 'deleted', $before, null);
            }, 3);
        } catch (QueryException $exception) {
            if (in_array((string) $exception->getCode(), ['23000', '19'], true)) {
                abort(409, 'User masih terhubung ke standar waktu atau riwayat operasional. Sesuaikan relasinya terlebih dahulu.');
            }throw $exception;
        }

        return response()->noContent();
    }

    private function authorizeMutation(Request $request, string $action): User
    {
        $actor = User::findOrFail($request->user()->id);
        abort_unless($actor->role === $request->user()->role && $actor->can('master.passengers.'.$action), 403, 'Akses tidak diizinkan.');

        return $actor;
    }

    private function checkRevision(Request $request, Passenger $passenger): void
    {
        abort_unless(hash_equals(PassengerMasterResource::revision($passenger), (string) $request->input('revision')), 409, 'User telah berubah. Tutup formulir lalu muat ulang data.');
    }

    private function term(string $value): string
    {
        return '%'.str_replace(['!', '%', '_', '['], ['!!', '!%', '!_', '!['], $value).'%';
    }

    /** @param array<string,mixed>|null $before
     * @param array<string,mixed>|null $after */
    private function audit(Request $request, Passenger $passenger, string $action, ?array $before, ?array $after): void
    {
        AuditLog::create(['actor_user_id' => $request->user()->id, 'actor_role' => $request->user()->role, 'action' => 'master.passengers.'.$action, 'subject_type' => Passenger::class, 'subject_id' => $passenger->id, 'before_values' => $before, 'after_values' => $after, 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'occurred_at' => now()]);
    }
}
