<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        DevelopmentSeeder::ensureAllowed();
        if (DB::table('role_permissions')->where('role', 'ga')->exists()
            || DB::table('audit_logs')->where('action', 'role_permissions.updated')->exists()) {
            return;
        }
        $abilities = ['dashboard.view', 'attendance.view', 'attendance.edit', 'reports.view', 'reports.export', 'reports.monthly.view', 'reports.monthly.export', 'audit.view', 'settings.view'];

        foreach (['drivers', 'passengers', 'vehicles', 'locations'] as $entity) {
            foreach (['view', 'create', 'edit'] as $action) {
                $abilities[] = 'master.'.$entity.'.'.$action;
            }
        }

        foreach ($abilities as $ability) {
            DevelopmentSeeder::record('role_permissions', ['role' => 'ga', 'ability' => $ability], []);
        }
    }
}
