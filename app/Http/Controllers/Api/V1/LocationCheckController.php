<?php

namespace App\Http\Controllers\Api\V1;

use App\Geofence;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CheckLocationRequest;
use App\Http\Resources\Api\V1\LocationCheckResource;
use App\Models\Location;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class LocationCheckController extends Controller
{
    public function __invoke(CheckLocationRequest $request, Geofence $geofence): JsonResponse
    {
        abort_unless($request->user()->driver()->exists(), 422, 'Profil Driver belum diatur.');
        $capturedAt = CarbonImmutable::parse($request->validated('captured_at'), 'UTC');
        $this->fixAge($capturedAt);
        $locations = Location::orderBy('id')->get();
        $result = $geofence->check((float) $request->validated('latitude'), (float) $request->validated('longitude'), (float) $request->validated('accuracy_meters'), $locations);
        $location = $result['status'] === 'inside' ? $locations->firstWhere('id', $result['location']['id']) : null;
        $now = CarbonImmutable::now('UTC');
        $opens = $location?->clockInSchedule($now)['opens'] ?? null;
        $beforeOpening = $opens !== null && $now->lessThan($opens);

        $age = $this->fixAge($capturedAt);

        return (new LocationCheckResource($result + [
            'accuracy_meters' => (float) $request->validated('accuracy_meters'),
            'captured_at' => $capturedAt->toISOString(),
            'checked_at' => $now->toISOString(),
            'valid_for_seconds' => max(0, (int) floor(config('gps.max_fix_age_seconds') - max(0, $age))),
            'attendance_recorded' => false,
            'clock_in_opens_at' => $opens?->toISOString(),
            'clock_in_available' => $opens !== null && ! $beforeOpening,
            'early_clock_in_available' => $beforeOpening,
        ]))->response()->header('Cache-Control', 'no-store, private');
    }

    private function fixAge(CarbonImmutable $capturedAt): float
    {
        $age = $capturedAt->diffInSeconds(now('UTC'), false);
        if ($age > config('gps.max_fix_age_seconds') || $age < -config('gps.future_tolerance_seconds')) {
            throw ValidationException::withMessages(['captured_at' => 'Posisi GPS sudah tidak mutakhir. Periksa waktu HP lalu ambil lokasi kembali.']);
        }

        return $age;
    }
}
