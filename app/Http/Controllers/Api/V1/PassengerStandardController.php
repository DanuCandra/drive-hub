<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SavePassengerStandardsRequest;
use App\Models\Passenger;
use App\Models\ServiceStandard;
use App\Models\User;
use App\PassengerStandardSettings;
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

    public function update(SavePassengerStandardsRequest $request, string $passenger, PassengerStandardSettings $settings): JsonResponse
    {
        DB::transaction(function () use ($request, $passenger, $settings): void {
            $actor = User::findOrFail($request->user()->id);
            abort_unless($actor->is_active && $actor->role === $request->user()->role, 403);
            $this->authorizeRead($actor);
            $profile = $this->query()->lockForUpdate()->findOrFail($passenger);
            $record = ServiceStandard::where('passenger_id', $profile->id)->lockForUpdate()->first();
            abort_unless(hash_equals(PassengerStandardSettings::revision($profile, $record), $request->validated('revision')), 409, 'Data User atau standar waktu telah berubah. Muat ulang sebelum menyimpan.');
            if ($profile->default_origin_type !== 'AST') {
                throw ValidationException::withMessages(['outbound_minutes' => 'User MESS tidak memerlukan durasi perjalanan AST.']);
            }
            $settings->save($request, $actor, $profile, $record, $request->safe()->only(PassengerStandardSettings::FIELDS));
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
            'revision' => PassengerStandardSettings::revision($profile, $record),
            'permissions' => collect(['create', 'edit', 'delete'])->mapWithKeys(
                fn (string $action): array => [$action => $request->user()->can('master.standards.'.$action)]
            )->all(),
            'outbound_minutes' => $profile->default_origin_type === 'AST' ? $record?->outbound_minutes : null,
            'return_minutes' => $profile->default_origin_type === 'AST' ? $record?->return_minutes : null,
        ]])->header('Cache-Control', 'no-store, private');
    }
}
