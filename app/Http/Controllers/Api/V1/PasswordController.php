<?php

namespace App\Http\Controllers\Api\V1;

use App\AuditRecorder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdatePasswordRequest;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PasswordController extends Controller
{
    public function __invoke(UpdatePasswordRequest $request): Response
    {
        $actor = $request->user();
        DB::transaction(function () use ($actor, $request): void {
            $actor->forceFill([
                'password' => $request->validated('password'),
                'must_change_password' => false,
                'remember_token' => Str::random(60),
            ])->save();
            AuditRecorder::record(
                action: 'auth.password_changed',
                request: $request,
                actor: $actor,
                subjectType: User::class,
                subjectId: $actor->getKey(),
            );
        });
        $request->session()->regenerate();
        Auth::guard('web')->login($actor, true);

        return response()->noContent()->header('Cache-Control', 'no-store, private');
    }
}
