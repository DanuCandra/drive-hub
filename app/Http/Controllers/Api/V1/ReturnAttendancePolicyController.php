<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveReturnAttendancePolicyRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\ReturnAttendancePolicy;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReturnAttendancePolicyController extends Controller
{
    public function show(Request $request, ReturnAttendancePolicy $policy): JsonResponse
    {
        abort_unless($request->user()->can('settings.view'), 403, 'Akses tidak diizinkan.');

        return $this->response($request, $policy, $policy->values());
    }

    public function update(SaveReturnAttendancePolicyRequest $request, ReturnAttendancePolicy $policy): JsonResponse
    {
        try {
            $values = DB::transaction(function () use ($request, $policy): array {
                $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
                abort_unless($actor->is_active && in_array($actor->role, ['ga', 'it'], true) && $actor->can('settings.view') && $actor->can('settings.edit'), 403);
                $record = DB::table('attendance_policies')->where('code', 'DEFAULT')->lockForUpdate()->first();
                $before = $policy->values($record);
                abort_unless(hash_equals($policy->revision($before), $request->validated('revision')), 409, 'Batas selisih telah berubah. Muat ulang sebelum menyimpan.');
                $after = [];
                foreach (array_keys($before) as $field) {
                    $value = $request->validated($field);
                    $after[$field] = $value === null ? null : (int) $value;
                }
                if ($before === $after) {
                    return $after;
                }
                $fields = $after + ['updated_by_user_id' => $actor->id, 'updated_at' => now('UTC')];
                $id = $record?->id;
                if ($id === null) {
                    $id = DB::table('attendance_policies')->insertGetId($fields + ['code' => 'DEFAULT', 'created_at' => now('UTC')]);
                } else {
                    DB::table('attendance_policies')->where('id', $id)->update($fields);
                }
                AuditLog::create(['actor_user_id' => $actor->id, 'actor_role' => $actor->role, 'action' => 'attendance_policy.updated', 'subject_type' => 'attendance_policy', 'subject_id' => $id, 'before_values' => $before, 'after_values' => $after, 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'occurred_at' => now('UTC')]);

                return $after;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, 'Batas selisih telah berubah. Muat ulang sebelum menyimpan.');
        }

        return $this->response($request, $policy, $values);
    }

    /** @param array<string, mixed> $values */
    private function response(Request $request, ReturnAttendancePolicy $policy, array $values): JsonResponse
    {
        return response()->json(['data' => $values + ['revision' => $policy->revision($values), 'can_edit' => $request->user()->can('settings.edit')]])->header('Cache-Control', 'no-store, private');
    }
}
