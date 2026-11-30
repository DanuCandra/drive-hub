<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\DepartureDriveInRequest;
use App\Http\Resources\Api\V1\DepartureDriveInResource;
use App\RecordDriveIn;
use Illuminate\Http\JsonResponse;

class DepartureDriveInController extends Controller
{
    public function __invoke(DepartureDriveInRequest $request, RecordDriveIn $record): JsonResponse
    {
        $result = $record->handle($request->user()->id, $request->validated(), 'departure', $request->ip(), $request->userAgent());

        return (new DepartureDriveInResource($result))->response()->setStatusCode($result['replayed'] ? 200 : 201)->header('Cache-Control', 'no-store, private');
    }
}
