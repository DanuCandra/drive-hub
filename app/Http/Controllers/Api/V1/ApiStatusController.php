<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ApiStatusResource;
use Illuminate\Http\JsonResponse;

class ApiStatusController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(): JsonResponse
    {
        return (new ApiStatusResource([
            'server_time' => now()->utc()->toISOString(),
        ]))->response()->header('Cache-Control', 'no-store, private');
    }
}
