<?php

namespace App;

use App\Models\AuditLog;
use App\Models\Passenger;
use App\Models\ServiceStandard;
use App\Models\User;
use Illuminate\Http\Request;

class PassengerStandardSettings
{
    public const FIELDS = ['outbound_minutes', 'return_minutes'];

    public static function revision(Passenger $profile, ?ServiceStandard $record): string
    {
        return hash_hmac('sha256', json_encode([
            'passenger' => $profile->only(['id', 'default_origin_type']),
            'standard' => $record?->only(['id', ...self::FIELDS]),
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }

    /** @param array<string, int|string|null> $durations */
    public function save(Request $request, User $actor, Passenger $profile, ?ServiceStandard $record, array $durations): void
    {
        $before = $record?->only(self::FIELDS);
        $after = array_replace(array_fill_keys(self::FIELDS, null), $before ?? []);
        $changed = false;
        foreach ($durations as $field => $minutes) {
            $value = $minutes === null ? null : (int) $minutes;
            if ($after[$field] === $value) {
                continue;
            }
            $action = $after[$field] === null ? 'create' : ($value === null ? 'delete' : 'edit');
            abort_unless($actor->can('master.standards.'.$action), 403, 'Izin untuk perubahan standar waktu ini tidak tersedia.');
            $after[$field] = $value;
            $changed = true;
        }
        if (! $changed) {
            return;
        }

        $action = $record ? 'updated' : 'created';
        if ($after['outbound_minutes'] === null && $after['return_minutes'] === null) {
            $record->delete();
            $action = 'deleted';
        } else {
            $record ??= new ServiceStandard(['passenger_id' => $profile->id, 'created_by_user_id' => $actor->id]);
            $record->fill($after + ['updated_by_user_id' => $actor->id])->save();
        }

        AuditLog::create([
            'actor_user_id' => $actor->id,
            'actor_role' => $actor->role,
            'action' => 'master.standards.'.$action,
            'subject_type' => ServiceStandard::class,
            'subject_id' => $record->id,
            'before_values' => $before,
            'after_values' => $action === 'deleted' ? null : $after,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'occurred_at' => now(),
        ]);
    }
}
