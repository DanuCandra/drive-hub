<?php

namespace App;

use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;

class AuditRecorder
{
    /**
     * @param  array<string, mixed>|null  $beforeValues
     * @param  array<string, mixed>|null  $afterValues
     */
    public static function record(
        string $action,
        ?Request $request = null,
        ?User $actor = null,
        ?string $actorRole = null,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?array $beforeValues = null,
        ?array $afterValues = null,
        CarbonInterface|string|null $occurredAt = null,
    ): AuditLog {
        $rawAgent = $request?->userAgent();
        $userAgent = is_string($rawAgent) && trim($rawAgent) !== ''
            ? mb_substr(trim($rawAgent), 0, 1000)
            : null;

        return AuditLog::create([
            'actor_user_id' => $actor?->getKey(),
            'actor_role' => $actorRole ?? $actor?->role,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'before_values' => $beforeValues,
            'after_values' => $afterValues,
            'ip_address' => $request?->ip(),
            'user_agent' => $userAgent,
            'occurred_at' => $occurredAt ?? now('UTC'),
        ]);
    }

    public static function portalLabel(?string $role): string
    {
        return match ($role) {
            'driver' => 'Portal Driver',
            'user' => 'Portal User',
            'security' => 'Dashboard Security',
            'ga' => 'Dashboard GA',
            'it' => 'Dashboard IT',
            default => 'Aplikasi',
        };
    }

    public static function summarizeUserAgent(?string $userAgent): ?string
    {
        if ($userAgent === null) {
            return null;
        }

        $ua = trim($userAgent);
        if ($ua === '') {
            return null;
        }

        $browser = match (true) {
            str_contains($ua, '; wv)') || (str_contains($ua, 'Android') && str_contains($ua, 'Version/') && str_contains($ua, 'Chrome/')) => 'Android WebView',
            str_contains($ua, 'Edg/') || str_contains($ua, 'EdgA/') || str_contains($ua, 'EdgiOS/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'SamsungBrowser/') => 'Samsung Internet',
            str_contains($ua, 'Firefox/') || str_contains($ua, 'FxiOS/') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => null,
        };

        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') || str_contains($ua, 'iPod') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Macintosh') || str_contains($ua, 'Mac OS X') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => null,
        };

        if ($browser !== null && $os !== null) {
            return $browser.' · '.$os;
        }

        if ($browser !== null) {
            return $browser;
        }

        if ($os !== null) {
            return $os;
        }

        return mb_substr($ua, 0, 60);
    }
}
