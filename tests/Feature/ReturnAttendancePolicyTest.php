<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ReturnAttendancePolicyTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->withoutVite();
    }

    /** @return array<string, mixed> */
    private function input(?int $late = 10): array
    {
        $data = $this->getJson('/api/v1/admin/return-policy')->assertOk()->json('data');

        return ['return_late_tolerance_minutes' => $late, 'revision' => $data['revision']];
    }

    public function test_policy_requires_an_active_admin_and_settings_permissions(): void
    {
        $this->getJson('/api/v1/admin/return-policy')->assertUnauthorized();
        foreach (['driver', 'user', 'ga'] as $role) {
            $this->flushSession();
            $this->actingAs(User::factory()->create(['role' => $role]));
            $this->getJson('/api/v1/admin/return-policy')->assertForbidden();
            $this->putJson('/api/v1/admin/return-policy', [])->assertForbidden();
        }
        $this->flushSession();
        $this->actingAs(User::factory()->it()->create(['is_active' => false]));
        $this->getJson('/api/v1/admin/return-policy')->assertUnauthorized();
    }

    public function test_unconfigured_values_remain_null_and_zero_is_a_real_configured_limit(): void
    {
        $actor = User::factory()->it()->create();
        $this->actingAs($actor);
        $this->getJson('/api/v1/admin/return-policy')->assertOk()->assertJsonMissingPath('data.return_early_tolerance_minutes')->assertJsonPath('data.return_late_tolerance_minutes', null)->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseCount('attendance_policies', 0);
        $this->putJson('/api/v1/admin/return-policy', $this->input(0))->assertOk()->assertJsonMissingPath('data.return_early_tolerance_minutes')->assertJsonPath('data.return_late_tolerance_minutes', 0);
        $this->assertDatabaseHas('attendance_policies', ['code' => 'DEFAULT', 'return_late_tolerance_minutes' => 0, 'updated_by_user_id' => $actor->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance_policy.updated', 'actor_user_id' => $actor->id]);
        $this->putJson('/api/v1/admin/return-policy', $this->input(null))->assertOk()->assertJsonMissingPath('data.return_early_tolerance_minutes')->assertJsonPath('data.return_late_tolerance_minutes', null);
    }

    public function test_no_op_save_does_not_create_an_audit_or_touch_other_policies(): void
    {
        $this->actingAs(User::factory()->it()->create());
        DB::table('attendance_policies')->insert(['code' => 'OTHER', 'return_late_tolerance_minutes' => 99]);
        $input = $this->input();
        $response = $this->putJson('/api/v1/admin/return-policy', $input + ['code' => 'OTHER'])->assertOk();
        $this->putJson('/api/v1/admin/return-policy', array_replace($input, ['revision' => $response->json('data.revision')]))->assertOk();
        $this->assertDatabaseCount('audit_logs', 1);
        $this->assertDatabaseHas('attendance_policies', ['code' => 'OTHER', 'return_late_tolerance_minutes' => 99]);
    }

    public function test_stale_revision_is_rejected_without_overwriting_the_latest_limit(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $stale = $this->input();
        $this->putJson('/api/v1/admin/return-policy', $stale)->assertOk();
        $this->putJson('/api/v1/admin/return-policy', array_replace($stale, ['return_late_tolerance_minutes' => 1]))->assertConflict();
        $this->assertDatabaseHas('attendance_policies', ['code' => 'DEFAULT', 'return_late_tolerance_minutes' => 10]);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_ga_view_and_edit_are_separate_permissions_and_the_modal_is_not_exposed_without_view(): void
    {
        $ga = User::factory()->ga()->create();
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'attendance.view']);
        $this->actingAs($ga);
        $this->get('/admin/ga/attendance')->assertOk()->assertDontSee('id="admin-return-policy"', false);
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'settings.view']);
        $input = $this->input();
        $this->getJson('/api/v1/admin/return-policy')->assertJsonPath('data.can_edit', false);
        $this->get('/admin/ga/attendance')->assertOk()->assertSee('id="admin-return-policy"', false);
        $this->putJson('/api/v1/admin/return-policy', $input)->assertForbidden();
        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'settings.edit']);
        $this->putJson('/api/v1/admin/return-policy', $input)->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance_policy.updated', 'actor_role' => 'ga']);
    }

    public function test_invalid_and_missing_limit_fields_do_not_change_the_policy(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $input = $this->input();
        foreach ([-1, 1.5, 2147483648, 'invalid'] as $value) {
            $this->putJson('/api/v1/admin/return-policy', array_replace($input, ['return_late_tolerance_minutes' => $value]))->assertUnprocessable()->assertJsonValidationErrors('return_late_tolerance_minutes');
        }
        unset($input['return_late_tolerance_minutes']);
        $this->putJson('/api/v1/admin/return-policy', $input)->assertUnprocessable()->assertJsonValidationErrors('return_late_tolerance_minutes');
        $this->assertDatabaseCount('attendance_policies', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_audit_failure_rolls_back_the_policy_save(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $input = $this->input();
        AuditLog::creating(function (): void {
            throw new \RuntimeException('Audit unavailable');
        });
        try {
            $this->putJson('/api/v1/admin/return-policy', $input)->assertStatus(500);
        } finally {
            AuditLog::flushEventListeners();
        }
        $this->assertDatabaseCount('attendance_policies', 0);
    }

    public function test_migration_removes_the_early_column_preserves_late_limit_and_archives_old_configuration(): void
    {
        $migration = require database_path('migrations/2026_11_30_083320_remove_early_return_tolerance_from_attendance_policies.php');
        $migration->down();
        $id = DB::table('attendance_policies')->insertGetId(['code' => 'DEFAULT', 'return_early_tolerance_minutes' => 12, 'return_late_tolerance_minutes' => 20]);
        $migration->up();
        $this->assertFalse(Schema::hasColumn('attendance_policies', 'return_early_tolerance_minutes'));
        $this->assertDatabaseHas('attendance_policies', ['id' => $id, 'return_late_tolerance_minutes' => 20]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance_policy.early_limit_removed', 'subject_id' => $id]);
    }

    public function test_removed_early_field_is_rejected_and_not_returned_by_the_api(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/admin/return-policy')->assertOk()->assertJsonMissingPath('data.return_early_tolerance_minutes');
        $this->putJson('/api/v1/admin/return-policy', $this->input() + ['return_early_tolerance_minutes' => 10])->assertUnprocessable()->assertJsonValidationErrors('return_early_tolerance_minutes');
    }
}
