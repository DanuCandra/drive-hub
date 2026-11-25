<?php

namespace App\Http\Controllers\Api\V1;

use App\AttendanceEngine;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AttendanceServiceResource;
use App\Http\Resources\Api\V1\AttendanceSessionResource;
use App\Models\Passenger;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class DriverContextController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor->role === 'driver', 403, 'Akses hanya untuk Driver.');
        $driver = $actor->driver()->first();
        if (! $driver) {
            throw ValidationException::withMessages([
                'driver' => 'Profil Driver belum dikonfigurasi. Hubungi petugas untuk melengkapi data Driver.',
            ]);
        }

        $now = CarbonImmutable::now('UTC');
        $today = $now->setTimezone('Asia/Jakarta')->toDateString();
        $tomorrow = $now->setTimezone('Asia/Jakarta')->addDay()->toDateString();
        $currentSession = $driver->workSessions()->where('status', '!=', 'completed')
            ->orderBy('service_date')->orderBy('id')->first()
            ?? $driver->workSessions()->where('service_date', '>=', $today)->where('service_date', '<', $tomorrow)
                ->where('status', 'completed')->orderBy('id')->first();
        $currentSession?->load(AttendanceEngine::RELATIONS);
        $standardDate = $currentSession && $currentSession->status !== 'completed'
            ? $currentSession->service_date->toDateString() : $today;

        $passengers = Passenger::query()
            ->whereIn('default_origin_type', ['AST', 'MESS'])
            ->whereHas('user', fn (Builder $user): Builder => $user->where('is_active', true)->where('role', 'user'))
            ->with([
                'user:id,name',
                'serviceStandards' => fn (HasMany $standards): HasMany => $standards->where('is_active', true)
                    ->orderBy('id'),
            ])->get()->sortBy([['user.name', 'asc'], ['id', 'asc']])->values();
        $vehicles = Vehicle::query()->where('is_active', true)
            ->orderBy('name')->orderBy('plate_number')->orderBy('id')->get();

        return response()->json(['data' => [
            'server_time' => AttendanceServiceResource::timestamp($now),
            'service_date' => $today,
            'driver' => [
                'id' => (string) $driver->getKey(),
                'name' => $actor->name,
                'nik' => $actor->nik,
                'default_origin_type' => $driver->default_origin_type,
                'default_return_destination_type' => $driver->default_return_destination_type,
                'default_passenger_id' => $driver->default_passenger_id === null ? null : (string) $driver->default_passenger_id,
                'default_vehicle_id' => $driver->default_vehicle_id === null ? null : (string) $driver->default_vehicle_id,
            ],
            'current_session' => $currentSession ? new AttendanceSessionResource($currentSession) : null,
            'passengers' => $passengers->map(function (Passenger $passenger) use ($standardDate): array {
                $standards = $passenger->serviceStandards->where('origin_type', $passenger->default_origin_type);
                $ambiguous = $standards->count() > 1;
                $standard = $ambiguous ? null : $standards->first();

                return [
                    'id' => (string) $passenger->getKey(),
                    'name' => $passenger->user->name,
                    'group' => $passenger->default_origin_type,
                    'standard' => $standard ? [
                        'id' => (string) $standard->getKey(),
                        'version' => $standard->version,
                        'pickup_at' => AttendanceServiceResource::timestamp(CarbonImmutable::parse($standardDate.' '.$standard->pickup_time, 'Asia/Jakarta')->utc()),
                        'outbound_minutes' => $standard->outbound_minutes,
                        'return_minutes' => $standard->return_minutes,
                    ] : null,
                    'standard_ambiguous' => $ambiguous,
                ];
            }),
            'vehicles' => $vehicles->map(fn (Vehicle $vehicle): array => [
                'id' => (string) $vehicle->getKey(),
                'name' => $vehicle->name,
                'plate_number' => $vehicle->plate_number,
            ]),
        ]]);
    }
}
