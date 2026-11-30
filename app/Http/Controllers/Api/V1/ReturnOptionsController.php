<?php

namespace App\Http\Controllers\Api\V1;

use App\DriveInOptions;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ReturnOptionsResource;
use App\Models\Driver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReturnOptionsController extends Controller
{
    public function __invoke(Request $request, DriveInOptions $options): JsonResponse
    {
        $input = $request->validate(['work_session_id' => ['required', 'integer', 'min:1']]);
        $driver = Driver::where('user_id', $request->user()->id)->first();
        abort_unless($driver, 422, 'Profil Driver belum diatur.');

        return (new ReturnOptionsResource($options->forDriver($driver, 'return', (int) $input['work_session_id'])))->response()->header('Cache-Control', 'no-store, private');
    }
}
