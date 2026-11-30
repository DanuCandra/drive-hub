<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolePermissionSeeder extends Seeder
{
    /**
     * IT already has unrestricted access. Extra menu abilities are fixtures for the planned permission screen.
     */
    public function run(): void
    {
        DevelopmentSeeder::ensureAllowed();
        if (DB::table('role_permissions')->where('role', 'ga')->exists()
            || DB::table('audit_logs')->where('action', 'role_permissions.updated')->exists()) {
            return;
        }
        $abilities = ['dashboard.view', 'attendance.view', 'attendance.edit', 'attendance.review', 'reports.view', 'reports.export'];

        foreach (['drivers', 'passengers', 'vehicles', 'locations', 'standards'] as $entity) {
            foreach (['view', 'create', 'edit'] as $action) {
                $abilities[] = 'master.'.$entity.'.'.$action;
            }
        }

        foreach ($abilities as $ability) {
            DevelopmentSeeder::record('role_permissions', ['role' => 'ga', 'ability' => $ability], []);
        }
    }
}
