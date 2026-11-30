<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\AccountProfileResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountProfileController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $account = $request->user();

        if ($account->role === 'driver') {
            $account->load(['driver.defaultVehicle', 'driver.defaultForPassengers.user', 'driver.defaultForPassengers.messLocation']);
        } elseif ($account->role === 'user') {
            $account->load(['passenger.messLocation', 'passenger.defaultDriver.user', 'passenger.defaultDriver.defaultVehicle']);
        }

        return (new AccountProfileResource($account))->response()->header('Cache-Control', 'no-store, private');
    }
}
