<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SavePassengerStandardsRequest;
use App\Models\AuditLog;
use App\Models\Passenger;
use App\Models\ServiceStandard;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PassengerStandardController extends Controller
{
    public function show(Request $request, string $passenger): JsonResponse
    {
        $this->authorizeRead($request->user());

        return $this->response($request, $this->query()->findOrFail($passenger));
    }

    public function update(SavePassengerStandardsRequest $request, string $passenger): JsonResponse
    {
        DB::transaction(function () use ($request, $passenger): void {
            $actor = User::findOrFail($request->user()->id);
            abort_unless($actor->is_active && $actor->role === $request->user()->role, 403);
            $this->authorizeRead($actor);
            $profile = $this->query()->lockForUpdate()->findOrFail($passenger);
            $record = ServiceStandard::where('passenger_id', $profile->id)->lockForUpdate()->first();
            abort_unless(hash_equals($this->revision($profile, $record), $request->validated('revision')), 409, 'Data User atau standar waktu telah berubah. Muat ulang sebelum menyimpan.');
            if ($profile->default_origin_type !== 'AST') {
                throw ValidationException::withMessages(['outbound_minutes' => 'User MESS tidak memerlukan durasi perjalanan AST.']);
            }
            $before = $record?->only(['outbound_minutes', 'return_minutes']);
            $after = [];
            $changed = false;
            foreach (['outbound_minutes', 'return_minutes'] as $field) {
                $minutes = $request->validated($field);
                $after[$field] = $minutes === null ? null : (int) $minutes;
                $previous = $before[$field] ?? null;
                if ($previous === $after[$field]) {
                    continue;
                }
                $changed = true;
                $action = $previous === null ? 'create' : ($after[$field] === null ? 'delete' : 'edit');
                abort_unless($actor->can('master.standards.'.$action), 403, 'Izin untuk perubahan standar waktu ini tidak tersedia.');
            }
            if (! $changed) {
                return;
            }
            $action = $record ? 'updated' : 'created';
            if ($after['outbound_minutes'] === null && $after['return_minutes'] === null) {
                $record->delete();
                $action = 'deleted';
            } else {
                $record ??= new ServiceStandard(['passenger_id' => $profile->id, 'created_by_user_id' => $actor->id]);
                $record->fill($after + ['updated_by_user_id' => $actor->id])->save();
            }
            AuditLog::create([
                'actor_user_id' => $actor->id,
                'actor_role' => $actor->role,
                'action' => 'master.standards.'.$action,
                'subject_type' => ServiceStandard::class,
                'subject_id' => $record->id,
                'before_values' => $before,
                'after_values' => $action === 'deleted' ? null : $after,
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
                'occurred_at' => now(),
            ]);
        }, 3);

        return $this->response($request, $this->query()->findOrFail($passenger));
    }

    /** @return Builder<Passenger> */
    private function query(): Builder
    {
        return Passenger::whereHas('user', fn (Builder $account): Builder => $account->where('role', 'user'));
    }

    private function authorizeRead(User $actor): void
    {
        abort_unless($actor->can('master.passengers.view') && $actor->can('master.standards.view'), 403, 'Akses tidak diizinkan.');
    }

    private function revision(Passenger $profile, ?ServiceStandard $record): string
    {
        return hash_hmac('sha256', json_encode([
            'passenger' => $profile->only(['id', 'default_origin_type']),
            'standard' => $record?->only(['id', 'outbound_minutes', 'return_minutes']),
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }

    private function response(Request $request, Passenger $profile): JsonResponse
    {
        $profile->load(['user:id,nik,name', 'messLocation:id,name', 'serviceStandard']);
        $record = $profile->serviceStandard;

        return response()->json(['data' => [
            'user' => [
                'id' => (string) $profile->id,
                'name' => $profile->user->name,
                'nik' => $profile->user->nik,
                'origin' => $profile->default_origin_type,
                'mess' => $profile->messLocation?->name,
            ],
            'revision' => $this->revision($profile, $record),
            'permissions' => collect(['create', 'edit', 'delete'])->mapWithKeys(
                fn (string $action): array => [$action => $request->user()->can('master.standards.'.$action)]
            )->all(),
            'outbound_minutes' => $profile->default_origin_type === 'AST' ? $record?->outbound_minutes : null,
            'return_minutes' => $profile->default_origin_type === 'AST' ? $record?->return_minutes : null,
        ]])->header('Cache-Control', 'no-store, private');
    }
}
