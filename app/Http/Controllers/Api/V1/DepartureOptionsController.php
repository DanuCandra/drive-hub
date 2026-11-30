<?php

namespace App\Http\Controllers\Api\V1;

use App\DriveInOptions;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\DepartureOptionsResource;
use App\Models\Driver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepartureOptionsController extends Controller
{
    public function __invoke(Request $request, DriveInOptions $options): JsonResponse
    {
        $driver = Driver::where('user_id', $request->user()->id)->first();
        abort_unless($driver, 422, 'Profil Driver belum diatur.');

        return (new DepartureOptionsResource($options->forDriver($driver)))->response()->header('Cache-Control', 'no-store, private');
    }
}
