<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $actor = $request->user();
        $sessionRole = $request->session()->get('drivehub.auth_role');
        if (! $actor instanceof User || ! $actor->is_active || ! in_array($actor->role, User::ROLES, true)
            || ($sessionRole !== null && $sessionRole !== $actor->role)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return $request->is('api/*')
                ? response()->json(['message' => 'Sesi berakhir. Silakan masuk kembali.'], 401)
                : redirect()->route('login');
        }

        $viaRemember = Auth::guard('web')->viaRemember();
        $request->session()->put('drivehub.auth_role', $actor->role);

        $response = $next($request);

        if ($viaRemember && Auth::guard('web')->check()) {
            Auth::guard('web')->login($actor, true);
        }

        return $response;
    }
}
