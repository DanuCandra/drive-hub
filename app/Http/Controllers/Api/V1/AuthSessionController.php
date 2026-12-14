<?php

namespace App\Http\Controllers\Api\V1;

use App\AuditRecorder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Resources\Api\V1\AccountResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class AuthSessionController extends Controller
{
    public function csrf(): Response
    {
        return response()->noContent()->header('Cache-Control', 'no-store, private');
    }

    public function store(LoginRequest $request): JsonResponse
    {
        $credentials = $request->safe()->only(['nik', 'password']);
        if (! Auth::guard('web')->attempt([...$credentials, 'is_active' => true, 'role' => User::ROLES], true)) {
            $attemptedNik = trim((string) $credentials['nik']);
            $candidate = User::query()->where('nik', $attemptedNik)->first(['id', 'nik', 'name', 'role', 'is_active']);
            $failureReason = match (true) {
                $candidate === null => 'NIK tidak terdaftar',
                ! $candidate->is_active => 'Akun nonaktif',
                ! in_array($candidate->role, User::ROLES, true) => 'Role tidak valid',
                default => 'Kata sandi salah',
            };

            AuditRecorder::record(
                action: 'auth.login_failed',
                request: $request,
                actor: $candidate,
                actorRole: $candidate?->role ?? 'guest',
                subjectType: $candidate !== null ? User::class : null,
                subjectId: $candidate?->getKey(),
                afterValues: [
                    'attempted_nik' => mb_substr($attemptedNik, 0, 50),
                    'failure_reason' => $failureReason,
                ],
            );

            throw ValidationException::withMessages(['nik' => 'NIK atau kata sandi belum sesuai.']);
        }
        $request->session()->regenerate();
        $actor = $request->user();
        $request->session()->put('password_hash_web', Auth::guard('web')->hashPasswordForCookie($actor->getAuthPassword()));
        $request->session()->put('drivehub.auth_role', $actor->role);
        try {
            AuditRecorder::record(
                action: 'auth.login',
                request: $request,
                actor: $actor,
                subjectType: User::class,
                subjectId: $actor->getKey(),
                afterValues: ['portal' => AuditRecorder::portalLabel($actor->role)],
            );
        } catch (\Throwable $exception) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            throw $exception;
        }

        return (new AccountResource($actor))->response()->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request): JsonResponse
    {
        return (new AccountResource($request->user()))->response()->header('Cache-Control', 'no-store, private');
    }

    public function destroy(Request $request): Response
    {
        $actor = $request->user();
        if ($actor instanceof User) {
            AuditRecorder::record(
                action: 'auth.logout',
                request: $request,
                actor: $actor,
                subjectType: User::class,
                subjectId: $actor->getKey(),
                afterValues: ['portal' => AuditRecorder::portalLabel($actor->role)],
            );
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent()->header('Cache-Control', 'no-store, private');
    }
}
