<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $connection = Schema::getConnection();
        $existing = $connection->table('role_permissions')->where('role', 'ga')->pluck('ability')->all();
        if (! in_array('reports.view', $existing, true)) {
            return;
        }

        $newAbilities = ['reports.monthly.view'];
        if (in_array('reports.export', $existing, true)) {
            $newAbilities[] = 'reports.monthly.export';
            if (in_array('settings.view', $existing, true) && in_array('settings.edit', $existing, true)) {
                $newAbilities[] = 'settings.test';
            }
        }

        $timestamp = now();
        foreach (array_diff($newAbilities, $existing) as $ability) {
            $connection->table('role_permissions')->insert([
                'role' => 'ga', 'ability' => $ability, 'created_at' => $timestamp, 'updated_at' => $timestamp,
            ]);
        }
    }

    public function down(): void
    {
        Schema::getConnection()->table('role_permissions')->where('role', 'ga')
            ->whereIn('ability', ['reports.monthly.view', 'reports.monthly.export', 'settings.test'])->delete();
    }
};
