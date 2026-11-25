<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (['attendance.view', 'attendance.edit', 'attendance.review'] as $ability) {
            Gate::define($ability, fn (User $user): bool => $user->is_active && (
                $user->role === 'it' || ($user->role === 'ga' && DB::table('role_permissions')
                    ->where('role', 'ga')->where('ability', $ability)->exists())
            ));
        }
        RateLimiter::for('drivehub-login', function (Request $request): array {
            $nik = $request->input('nik');
            $identity = is_string($nik) ? mb_strtolower(trim($nik)) : 'invalid';

            return [
                Limit::perMinute(5)->by('login:'.hash('sha256', $identity.'|'.$request->ip())),
                Limit::perMinute(60)->by('login-ip:'.$request->ip()),
            ];
        });
        RateLimiter::for('drivehub-password', fn (Request $request): Limit => Limit::perMinute(5)->by('password:'.$request->user()?->getAuthIdentifier().'|'.$request->ip())
        );
    }
}
