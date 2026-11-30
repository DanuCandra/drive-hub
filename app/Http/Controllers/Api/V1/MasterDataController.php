<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveMasterRecordRequest;
use App\Http\Resources\Api\V1\MasterRecordResource;
use App\Models\AuditLog;
use App\Models\Driver;
use App\Models\Passenger;
use App\Models\ServiceStandard;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\WorkSession;
use App\Models\WorkSessionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MasterDataController extends Controller
{
    /** @var array<string, class-string<Model>> */
    private const MODELS = [
        'accounts' => User::class, 'drivers' => Driver::class, 'passengers' => Passenger::class,
        'vehicles' => Vehicle::class, 'standards' => ServiceStandard::class,
    ];

    public function index(Request $request, string $entity): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('master.'.$entity.'.view'), 403, 'Akses tidak diizinkan.');
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'], 'active' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'between:1,100'],
            'origin_type' => ['nullable', 'in:AST,MESS'],
        ]);
        $query = $this->query($request, $entity);
        if ($entity === 'standards') {
            $query->where('is_active', true);
        }
        if (isset($filters['active'])) {
            if (in_array($entity, ['drivers', 'passengers'], true)) {
                $query->whereHas('user', fn (Builder $user) => $user->where('is_active', $filters['active']));
            } else {
                $query->where('is_active', $filters['active']);
            }
        }
        if (! empty($filters['q'])) {
            $term = '%'.str_replace(['%', '_', '['], ['[%]', '[_]', '[[]'], $filters['q']).'%';
            if (in_array($entity, ['drivers', 'passengers'], true)) {
                $query->whereHas('user', fn (Builder $user) => $user->where(fn (Builder $search) => $search->where('name', 'like', $term)->orWhere('nik', 'like', $term)));
            } elseif ($entity === 'standards') {
                $query->whereHas('passenger.user', fn (Builder $user) => $user->where('name', 'like', $term));
            } else {
                $key = match ($entity) {
                    'accounts' => 'nik', 'vehicles' => 'plate_number', default => 'code'
                };
                $query->where(fn (Builder $search) => $search->where('name', 'like', $term)->orWhere($key, 'like', $term));
            }
        }
        if ($entity === 'passengers') {
            if (isset($filters['origin_type'])) {
                $query->where('default_origin_type', $filters['origin_type']);
            }
        }

        return MasterRecordResource::collection($query->orderByDesc('id')->paginate($filters['per_page'] ?? 20)->withQueryString());
    }

    public function show(Request $request, string $entity, string $record): MasterRecordResource
    {
        abort_unless($request->user()->can('master.'.$entity.'.view'), 403, 'Akses tidak diizinkan.');

        return new MasterRecordResource($this->query($request, $entity)->findOrFail($record));
    }

    public function store(SaveMasterRecordRequest $request, string $entity): JsonResponse
    {
        abort_unless(in_array($entity, ['accounts', 'vehicles', 'standards'], true), 405);

        return $this->save($request, $entity, null)->response()->setStatusCode(201);
    }

    public function update(SaveMasterRecordRequest $request, string $entity, string $record): MasterRecordResource
    {
        return $this->save($request, $entity, $record);
    }

    private function query(Request $request, string $entity): Builder
    {
        abort_if($entity === 'standards', 410, 'Kelola standar waktu melalui User.');
        abort_unless(isset(self::MODELS[$entity]), 404);
        $query = self::MODELS[$entity]::query();
        if ($entity === 'accounts' && $request->user()->role !== 'it') {
            $query->whereIn('role', ['driver', 'user']);
        }
        if (in_array($entity, ['drivers', 'passengers'], true)) {
            $query->whereHas('user', fn (Builder $user) => $user->where('role', $entity === 'drivers' ? 'driver' : 'user'));
        }

        return match ($entity) {
            'drivers' => $query->with(['user', 'defaultVehicle', 'defaultPassenger.user']),
            'passengers' => $query->with(['user', 'defaultDriver.user']),
            'standards' => $query->with(['passenger.user']),
            default => $query,
        };
    }

    private function save(SaveMasterRecordRequest $request, string $entity, ?string $id): MasterRecordResource
    {
        abort_if($entity === 'standards', 410, 'Kelola standar waktu melalui User.');
        try {
            $record = DB::transaction(function () use ($request, $entity, $id): Model {
                User::query()->where('role', 'it')->orderBy('id')->lockForUpdate()->get(['id']);
                abort_unless(User::query()->whereKey($request->user()->getKey())->where('is_active', true)->whereIn('role', ['ga', 'it'])->exists(), 403);
                $record = $id ? $this->query($request, $entity)->lockForUpdate()->findOrFail($id) : new (self::MODELS[$entity]);
                if ($id && ! hash_equals(MasterRecordResource::revision($record), $request->validated('revision'))) {
                    abort(409, 'Data telah berubah. Muat ulang sebelum menyimpan.');
                }
                $values = Arr::except($request->validated(), ['reason', 'revision']);
                $before = Arr::except($record->getAttributes(), ['password', 'remember_token']);
                match ($entity) {
                    'accounts' => $this->account($request, $record, $values),
                    'drivers' => $this->driver($record, $values),
                    'passengers' => $this->passenger($record, $values),
                    'standards' => $record = $this->standard($request, $record, $values),
                    default => $record->fill($values)->save(),
                };
                $this->audit($request, $record, $id ? 'updated' : 'created', $before);

                return $record;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            abort(409, 'Data dengan identitas yang sama baru saja disimpan. Muat ulang dan periksa kembali.');
        }

        return new MasterRecordResource($this->query($request, $entity)->findOrFail($record->getKey()));
    }

    /** @param array<string, mixed> $values */
    private function account(Request $request, User $record, array $values): void
    {
        $changingRole = $record->exists && $record->role !== $values['role'];
        if ($changingRole) {
            if (User::query()->whereKey($request->user()->getKey())->value('role') !== 'it') {
                throw ValidationException::withMessages(['role' => 'Hanya IT yang dapat mengubah peran akun.']);
            }
            if ($record->role === 'it' && $record->is_active && ! User::query()->where('role', 'it')->where('is_active', true)->where('id', '!=', $record->id)->exists()) {
                throw ValidationException::withMessages(['role' => 'Harus tersedia minimal satu akun IT aktif.']);
            }
            $this->releaseRoleDefaults($request, $record);
        }
        if ($record->exists && (string) $record->getKey() === (string) $request->user()->getKey() && ! $values['is_active']) {
            throw ValidationException::withMessages(['is_active' => 'Akun yang sedang digunakan tidak dapat dinonaktifkan.']);
        }
        $record->fill(Arr::except($values, ['role', 'is_active']));
        $record->forceFill(Arr::only($values, ['role', 'is_active']))->save();
        if ($record->role === 'driver') {
            Driver::firstOrCreate(['user_id' => $record->getKey()], ['default_origin_type' => 'AST', 'default_return_destination_type' => 'AST']);
        } elseif ($record->role === 'user') {
            Passenger::firstOrCreate(['user_id' => $record->getKey()], ['default_origin_type' => 'AST']);
        }
    }

    private function releaseRoleDefaults(Request $request, User $account): void
    {
        $driver = $account->role === 'driver' ? $account->driver()->lockForUpdate()->first() : null;
        $passenger = $account->role === 'user' ? $account->passenger()->lockForUpdate()->first() : null;
        $openDriverSession = $driver && WorkSession::query()->where('driver_id', $driver->id)->where('status', '!=', 'completed')->exists();
        $openPassengerService = $passenger && WorkSessionService::query()->where('passenger_id', $passenger->id)
            ->whereHas('workSession', fn (Builder $session) => $session->where('status', '!=', 'completed'))->exists();
        if ($openDriverSession || $openPassengerService) {
            throw ValidationException::withMessages(['role' => 'Selesaikan layanan akun ini sebelum mengubah peran.']);
        }
        $profiles = [];
        if ($driver) {
            $profiles[] = [$driver, ['default_vehicle_id' => null, 'default_passenger_id' => null]];
            foreach ($driver->defaultForPassengers()->lockForUpdate()->get() as $related) {
                $profiles[] = [$related, ['default_driver_id' => null]];
            }
        }
        if ($passenger) {
            $profiles[] = [$passenger, ['default_driver_id' => null]];
            foreach ($passenger->defaultForDrivers()->lockForUpdate()->get() as $related) {
                $profiles[] = [$related, ['default_passenger_id' => null]];
            }
        }
        foreach ($profiles as [$profile, $values]) {
            $before = $profile->getAttributes();
            $profile->fill($values)->save();
            $this->audit($request, $profile, 'updated', $before);
        }
    }

    /** @param array<string, mixed> $values */
    private function driver(Driver $record, array $values): void
    {
        if (! empty($values['default_vehicle_id'])) {
            $this->requireActive(Vehicle::class, $values['default_vehicle_id'], 'default_vehicle_id');
        }
        if (! empty($values['default_passenger_id'])) {
            $passenger = $this->requireActive(Passenger::class, $values['default_passenger_id'], 'default_passenger_id');
            if ($passenger->default_origin_type !== $values['default_origin_type']) {
                throw ValidationException::withMessages(['default_passenger_id' => 'User harus sesuai asal kendaraan.']);
            }
        }
        $record->fill($values)->save();
    }

    /** @param array<string, mixed> $values */
    private function passenger(Passenger $record, array $values): void
    {
        if (! empty($values['default_driver_id'])) {
            $this->requireActive(Driver::class, $values['default_driver_id'], 'default_driver_id');
        }
        if ($record->defaultForDrivers()->where('default_origin_type', '!=', $values['default_origin_type'])->exists()) {
            throw ValidationException::withMessages(['default_origin_type' => 'Sesuaikan default Driver yang memakai User ini terlebih dahulu.']);
        }
        $record->fill($values)->save();
    }

    /** @param array<string, mixed> $values */
    private function standard(Request $request, ServiceStandard $record, array $values): ServiceStandard
    {
        if ($record->exists && ($record->passenger_id !== (int) $values['passenger_id'] || $record->origin_type !== $values['origin_type'])) {
            throw ValidationException::withMessages(['passenger_id' => 'User dan kelompok standar tidak dapat diganti.']);
        }
        $passenger = $this->requireActive(Passenger::class, $values['passenger_id'], 'passenger_id');
        if ($passenger->default_origin_type !== $values['origin_type']) {
            throw ValidationException::withMessages(['origin_type' => 'Asal harus sesuai kelompok User.']);
        }
        $previous = ServiceStandard::where('passenger_id', $passenger->getKey())
            ->where('origin_type', $values['origin_type'])->orderByDesc('version')->lockForUpdate()->first();
        if ($record->exists && $previous?->id !== $record->id) {
            abort(409, 'Standar telah berubah. Muat ulang sebelum menyimpan.');
        }
        if (! $record->exists && $previous) {
            throw ValidationException::withMessages(['passenger_id' => 'Standar User sudah tersedia. Edit standar yang ada.']);
        }
        if ($values['origin_type'] === 'MESS') {
            $values['outbound_minutes'] = 0;
            $values['return_minutes'] = 0;
        }
        if ($previous) {
            $before = $previous->getAttributes();
            $previous->is_active = false;
            $previous->save();
            $this->audit($request, $previous, 'replaced', $before);
        }
        if ($record->exists) {
            $record = new ServiceStandard;
        }
        $record->fill($values)->forceFill([
            'version' => ($previous?->version ?? 0) + 1, 'timezone' => 'Asia/Jakarta',
            'is_active' => true, 'created_by_user_id' => $request->user()->getKey(),
        ])->save();

        return $record;
    }

    /** @param class-string<Model> $model */
    private function requireActive(string $model, mixed $id, string $field): Model
    {
        $query = $model::query();
        if (in_array($model, [Driver::class, Passenger::class], true)) {
            $query->whereHas('user', fn (Builder $user) => $user->where('is_active', true)->where('role', $model === Driver::class ? 'driver' : 'user'));
        } else {
            $query->where('is_active', true);
        }
        $record = $query->find($id);
        if (! $record) {
            throw ValidationException::withMessages([$field => 'Pilihan tidak tersedia atau sudah nonaktif.']);
        }

        return $record;
    }

    /** @param array<string, mixed> $before */
    private function audit(Request $request, Model $record, string $action, array $before): void
    {
        AuditLog::create([
            'actor_user_id' => $request->user()->getKey(), 'actor_role' => $request->user()->role,
            'action' => 'master.'.$record->getTable().'.'.$action, 'subject_type' => $record::class,
            'subject_id' => $record->getKey(), 'before_values' => $before ?: null,
            'after_values' => Arr::except($record->getAttributes(), ['password', 'remember_token']),
            'reason' => $request->validated('reason'), 'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000), 'occurred_at' => now(),
        ]);
    }
}
