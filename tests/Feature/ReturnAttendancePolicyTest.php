<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class ReturnAttendancePolicyTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_old_return_policy_and_review_endpoints_cannot_write(): void
    {
        $this->actingAs(User::factory()->it()->create());
        $this->getJson('/api/v1/admin/return-policy')->assertNotFound();
        $this->putJson('/api/v1/admin/return-policy', ['return_late_tolerance_minutes' => 10])->assertNotFound();
        $this->postJson('/api/v1/admin/attendance/1/reviews', ['action' => 'accepted_as_reasonable'])->assertGone();
    }
}
