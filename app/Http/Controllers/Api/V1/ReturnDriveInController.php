<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReturnDriveInRequest;
use App\Http\Resources\Api\V1\ReturnDriveInResource;
use App\RecordDriveIn;
use Illuminate\Http\JsonResponse;

class ReturnDriveInController extends Controller
{
    public function __invoke(ReturnDriveInRequest $request, RecordDriveIn $record): JsonResponse
    {
        $result = $record->handle($request->user()->id, $request->validated(), 'return', $request->ip(), $request->userAgent());

        return (new ReturnDriveInResource($result))->response()->setStatusCode($result['replayed'] ? 200 : 201)->header('Cache-Control', 'no-store, private');
    }
}
