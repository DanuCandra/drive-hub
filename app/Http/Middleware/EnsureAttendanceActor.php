<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAttendanceActor
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $expectedActor = $request->header('X-DriveHub-Actor');

        abort_if(
            $expectedActor !== null && $expectedActor !== (string) $request->user()?->getAuthIdentifier(),
            412,
            'Masuk kembali dengan akun yang menyimpan tindakan ini.',
        );

        return $next($request);
    }
}
