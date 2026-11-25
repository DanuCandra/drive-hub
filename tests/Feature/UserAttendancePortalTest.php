<?php

namespace Tests\Feature;

use App\Models\Passenger;
use App\Models\ServiceConfirmation;
use App\Models\ServiceStandard;
use App\Models\User;
use App\Models\WorkSession;
use App\Models\WorkSessionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class UserAttendancePortalTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo(CarbonImmutable::parse('2026-11-24T08:00:00+07:00'));
    }

    public function test_detail_is_only_available_to_the_user_of_that_phase_without_internal_session_data(): void
    {
        $morning = WorkSessionService::factory()->create();
        $other = WorkSessionService::factory()->for($morning->workSession)->returning()->create();
        $url = '/api/v1/attendance/services/'.$morning->id;

        $this->getJson($url)->assertUnauthorized();
        $this->actingAs($morning->workSession->driver->user)->getJson($url)->assertForbidden();
        $this->actingAs($morning->passenger->user)->getJson($url)->assertOk()
            ->assertJsonPath('data.id', (string) $morning->id)->assertJsonPath('data.can_confirm', true)
            ->assertJsonMissingPath('data.notes')->assertJsonMissingPath('data.recognized')
            ->assertJsonMissingPath('data.revisions')->assertJsonMissingPath('data.services');
        $this->getJson('/api/v1/attendance/services/'.$other->id)->assertNotFound();
        $this->getJson('/api/v1/attendance/services?passenger_id='.$other->passenger_id)->assertJsonCount(1, 'data');
    }

    public function test_home_retains_pending_overnight_services_and_today_confirmations_but_excludes_old_closed_work(): void
    {
        $passenger = Passenger::factory()->create();
        $standard = ServiceStandard::factory()->for($passenger)->create();
        $factory = WorkSessionService::factory()->for($passenger)->state(['service_standard_id' => $standard->id]);
        $today = $factory->create();
        ServiceConfirmation::factory()->for($today, 'service')->create();
        $pending = $factory->for(WorkSession::factory()->state(['service_date' => '2026-11-23']))->create();
        $oldConfirmed = $factory->for(WorkSession::factory()->state(['service_date' => '2026-11-22']))->create();
        ServiceConfirmation::factory()->for($oldConfirmed, 'service')->create();
        $factory->for(WorkSession::factory()->state(['service_date' => '2026-11-21', 'status' => 'completed']))->create();
        WorkSessionService::factory()->create();

        $response = $this->actingAs($passenger->user)->getJson('/api/v1/attendance/services?scope=current&per_page=1')->assertOk();

        $response->assertJsonPath('meta.total', 2)->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('service_date', '2026-11-24')->assertJsonPath('data.0.id', (string) $pending->id);
        $this->getJson('/api/v1/attendance/services?scope=current&per_page=1&page=2')
            ->assertJsonPath('data.0.id', (string) $today->id)->assertJsonPath('data.0.confirmation_state', 'confirmed');
    }

    public function test_history_month_and_confirmation_status_filter_only_own_phases(): void
    {
        $passenger = Passenger::factory()->create();
        $standard = ServiceStandard::factory()->for($passenger)->create();
        foreach (['2026-10-31', '2026-11-01', '2026-11-30', '2026-12-01'] as $day) {
            $service = WorkSessionService::factory()->for($passenger)->state(['service_standard_id' => $standard->id])->for(WorkSession::factory()->state(['service_date' => $day]))->create();
            if ($day === '2026-11-30') {
                ServiceConfirmation::factory()->for($service, 'service')->create();
            }
        }

        $this->actingAs($passenger->user)->getJson('/api/v1/attendance/services?month=2026-11')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/attendance/services?month=2026-11&status=confirmed')->assertJsonCount(1, 'data')->assertJsonPath('data.0.service_date', '2026-11-30');
        $this->getJson('/api/v1/attendance/services?month=2026-11&status=pending')->assertJsonCount(1, 'data')->assertJsonPath('data.0.service_date', '2026-11-01');
        $this->getJson('/api/v1/attendance/services?scope=invalid&month=2026-13&status=completed&per_page=0&page=0')->assertUnprocessable()->assertJsonValidationErrors(['scope', 'month', 'status', 'per_page', 'page']);
    }

    public function test_closed_and_waiting_return_are_truthful_without_exposing_the_morning_user(): void
    {
        $service = WorkSessionService::factory()->returning('MESS')->create();

        $this->actingAs($service->passenger->user)->getJson('/api/v1/attendance/services/'.$service->id)
            ->assertOk()->assertJsonPath('data.can_confirm', false)->assertJsonPath('data.confirmation_state', 'waiting_departure');
        $service->workSession->update(['status' => 'completed']);
        $this->getJson('/api/v1/attendance/services/'.$service->id)->assertJsonPath('data.confirmation_state', 'closed');
        $this->actingAs(User::factory()->it()->create())->getJson('/api/v1/attendance/services')->assertForbidden();
    }
}
