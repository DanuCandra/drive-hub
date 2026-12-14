<?php

namespace App\Http\Controllers;

use App\AuditRecorder;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminLogoutController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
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

        return redirect()->route('login');
    }
}
