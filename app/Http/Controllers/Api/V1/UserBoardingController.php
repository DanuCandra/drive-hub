<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ConfirmBoardingRequest;
use App\Http\Resources\Api\V1\BoardingConfirmationResource;
use App\RecordUserConfirmation;
use Illuminate\Http\JsonResponse;

class UserBoardingController extends Controller
{
    public function __invoke(ConfirmBoardingRequest $request, string $service, RecordUserConfirmation $record): JsonResponse
    {
        $result = $record->handle($request->user()->id, $service, $request->validated(), 'departure', $request->ip(), $request->userAgent());

        return (new BoardingConfirmationResource($result))->response()->setStatusCode($result['replayed'] ? 200 : 201)->header('Cache-Control', 'no-store, private');
    }
}
