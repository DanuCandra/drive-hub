<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AdminOverviewResource;
use App\Models\Driver;
use App\Models\Location;
use App\Models\Passenger;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminOverviewController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        abort_unless($request->user()->can('dashboard.view'), 403, 'Akses tidak diizinkan.');

        return (new AdminOverviewResource([
            'drivers' => Driver::query()->count(),
            'users' => Passenger::query()->count(),
            'vehicles' => Vehicle::query()->count(),
            'locations' => Location::query()->count(),
            'updated_at' => now('UTC')->toIso8601String(),
        ]))->response()->header('Cache-Control', 'no-store, private');
    }
}
