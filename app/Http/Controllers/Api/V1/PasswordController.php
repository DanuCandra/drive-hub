<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdatePasswordRequest;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class PasswordController extends Controller
{
    public function __invoke(UpdatePasswordRequest $request): Response
    {
        $actor = $request->user();
        DB::transaction(function () use ($actor, $request): void {
            $actor->forceFill(['password' => $request->validated('password'), 'must_change_password' => false])->save();
            AuditLog::create([
                'actor_user_id' => $actor->getKey(), 'actor_role' => $actor->role,
                'action' => 'auth.password_changed', 'subject_type' => User::class,
                'subject_id' => $actor->getKey(), 'occurred_at' => now(),
                'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(),
            ]);
        });
        $request->session()->regenerate();

        return response()->noContent()->header('Cache-Control', 'no-store, private');
    }
}
