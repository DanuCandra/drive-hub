<?php

namespace App\Http\Controllers\Api\V1;

use App\AdminPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SaveRolePermissionsRequest;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class RolePermissionController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->data()])->header('Cache-Control', 'no-store, private');
    }

    public function update(SaveRolePermissionsRequest $request): JsonResponse
    {
        $result = DB::transaction(function () use ($request): array {
            User::where('role', 'it')->orderBy('id')->lockForUpdate()->get(['id']);
            abort_unless(User::whereKey($request->user()->id)->where('role', 'it')->where('is_active', true)->exists(), 403);
            $before = DB::table('role_permissions')->where('role', 'ga')->orderBy('ability')->lockForUpdate()->pluck('ability')->all();
            abort_unless(hash_equals($this->revision($before), $request->validated('revision')), 409, 'Pengaturan telah berubah. Muat ulang sebelum menyimpan.');
            $permissions = $request->validated('permissions');
            sort($permissions);
            DB::table('role_permissions')->where('role', 'ga')->delete();
            if ($permissions !== []) {
                $timestamp = now();
                DB::table('role_permissions')->insert(array_map(fn (string $ability): array => [
                    'role' => 'ga', 'ability' => $ability, 'created_at' => $timestamp, 'updated_at' => $timestamp,
                ], $permissions));
            }
            AuditLog::create(['actor_user_id' => $request->user()->id, 'actor_role' => 'it', 'action' => 'role_permissions.updated', 'subject_type' => 'role', 'subject_id' => null, 'before_values' => ['role' => 'ga', 'permissions' => $before], 'after_values' => ['role' => 'ga', 'permissions' => $permissions], 'ip_address' => $request->ip(), 'user_agent' => $request->userAgent(), 'occurred_at' => now()]);

            return $this->data();
        }, 3);

        return response()->json(['data' => $result])->header('Cache-Control', 'no-store, private');
    }

    private function data(): array
    {
        $permissions = DB::table('role_permissions')->where('role', 'ga')->orderBy('ability')->pluck('ability')->all();

        return [
            'role' => 'ga',
            'groups' => AdminPermissions::groups(),
            'permissions' => array_values(array_intersect($permissions, AdminPermissions::abilities())),
            'revision' => $this->revision($permissions),
        ];
    }

    private function revision(array $permissions): string
    {
        sort($permissions);

        return hash_hmac('sha256', json_encode($permissions, JSON_THROW_ON_ERROR), config('app.key'));
    }
}
