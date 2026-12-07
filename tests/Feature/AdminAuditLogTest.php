<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkSession;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminAuditLogTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_filters_combine_wib_date_category_and_actor_search(): void
    {
        $actor = User::factory()->driver()->create(['name' => 'Budi', 'nik' => 'DRV100']);
        $entry = AuditLog::create([
            'actor_user_id' => $actor->id, 'actor_role' => 'driver',
            'action' => 'attendance.return_reassigned', 'occurred_at' => '2026-12-06T17:00:00Z',
        ]);
        foreach ([
            ['attendance.return_reassigned', '2026-12-06T16:59:59.999999Z'],
            ['attendance.return_reassigned', '2026-12-07T17:00:00Z'],
            ['auth.login', '2026-12-07T10:00:00Z'],
        ] as [$action, $occurredAt]) {
            AuditLog::create(['actor_user_id' => $actor->id, 'action' => $action, 'occurred_at' => $occurredAt]);
        }
        AuditLog::create(['action' => 'attendance.return_reassigned', 'occurred_at' => '2026-12-07T04:00:00Z']);

        $this->actingAs(User::factory()->it()->create())
            ->getJson('/api/v1/admin/audit?date_from=2026-12-07&date_to=2026-12-07&category=clock-out&q=DRV100')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', (string) $entry->id)
            ->assertJsonPath('data.0.actor_name', 'Budi')
            ->assertJsonPath('data.0.action', 'Mengganti pihak Clock Out')
            ->assertJsonPath('meta.unfiltered_total', 5)
            ->assertJsonMissingPath('data.0.changes');
        $this->getJson('/api/v1/admin/audit?q=Mengganti%20pihak')->assertJsonPath('meta.total', 4);
        $this->getJson('/api/v1/admin/audit?q=%25')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/admin/audit?date_from=2026-12-08&date_to=2026-12-07')->assertUnprocessable()->assertJsonValidationErrors('date_to');
    }

    public function test_detail_returns_the_changed_fields_without_disclosing_raw_audit_data(): void
    {
        $entry = AuditLog::create([
            'action' => 'attendance.return_reassigned', 'subject_type' => WorkSession::class, 'subject_id' => 9,
            'before_values' => ['recipient_name' => 'Security', 'plate_number' => 'H 123', 'password' => 'secret-old'],
            'after_values' => ['recipient_name' => 'User MESS', 'plate_number' => 'H 123', 'password' => 'secret-new'],
            'ip_address' => '192.0.2.1', 'user_agent' => 'Client detail', 'occurred_at' => now(),
        ]);

        $this->actingAs(User::factory()->it()->create())
            ->getJson('/api/v1/admin/audit/'.$entry->id)
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('data.actor_name', 'Sistem')
            ->assertJsonPath('data.target', 'Sesi kerja #9')
            ->assertJsonPath('data.changes', [[
                'field' => 'recipient_name', 'label' => 'Pihak Clock Out', 'before' => 'Security', 'after' => 'User MESS',
            ]])
            ->assertDontSee('secret-new')->assertDontSee('secret-old')->assertDontSee('192.0.2.1')->assertDontSee('Client detail');
    }

    public function test_ga_requires_the_audit_permission_for_the_page_and_both_endpoints(): void
    {
        $entry = AuditLog::create(['action' => 'auth.login', 'occurred_at' => now()]);
        $index = '/api/v1/admin/audit';
        $detail = $index.'/'.$entry->id;
        $this->getJson($index)->assertUnauthorized();
        $this->actingAs(User::factory()->ga()->create());
        $this->get('/admin/ga/audit')->assertNotFound();
        $this->getJson($index)->assertForbidden();
        $this->getJson($detail)->assertForbidden();
        $this->getJson($index.'/99999')->assertForbidden();

        DB::table('role_permissions')->insert(['role' => 'ga', 'ability' => 'audit.view', 'created_at' => now(), 'updated_at' => now()]);
        $this->withoutVite()->get('/admin/ga/audit')->assertOk()->assertSee('id="admin-audit-log"', false);
        $this->getJson($index)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($detail)->assertOk()->assertJsonPath('data.changes', []);
        $this->getJson($index.'/99999')->assertNotFound();
    }

    public function test_security_cannot_read_the_audit_log(): void
    {
        $this->actingAs(User::factory()->security()->create())
            ->getJson('/api/v1/admin/audit')->assertForbidden();
    }
}
