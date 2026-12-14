<?php

namespace App\Http\Controllers\Api\V1;

use App\AuditRecorder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdatePasswordRequest;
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
            AuditRecorder::record(
                action: 'auth.password_changed',
                request: $request,
                actor: $actor,
                subjectType: User::class,
                subjectId: $actor->getKey(),
            );
        });
        $request->session()->regenerate();

        return response()->noContent()->header('Cache-Control', 'no-store, private');
    }
}
