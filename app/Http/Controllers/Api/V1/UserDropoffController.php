<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ConfirmDropoffRequest;
use App\Http\Resources\Api\V1\DropoffConfirmationResource;
use App\RecordUserConfirmation;
use Illuminate\Http\JsonResponse;

class UserDropoffController extends Controller
{
    public function __invoke(ConfirmDropoffRequest $request, string $service, RecordUserConfirmation $record): JsonResponse
    {
        $result = $record->handle($request->user()->id, $service, $request->validated(), 'return', $request->ip(), $request->userAgent());

        return (new DropoffConfirmationResource($result))->response()->setStatusCode($result['replayed'] ? 200 : 201)->header('Cache-Control', 'no-store, private');
    }
}
