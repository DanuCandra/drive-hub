<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\User;
use App\Models\WorkSession;
use App\Models\WorkSessionService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DriverHistoryFilterTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->travelTo(CarbonImmutable::parse('2026-11-23T20:00:00+07:00'));
    }

    public function test_month_filter_includes_first_and_last_days_and_excludes_foreign_driver_and_adjacent_months(): void
    {
        $driver = Driver::factory()->create();
        $first = WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-01']);
        $last = WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-30']);
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-10-31']);
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-12-01']);
        $foreign = WorkSession::factory()->create(['service_date' => '2026-11-30']);

        $this->actingAs($driver->user)->getJson('/api/v1/attendance/sessions?month=2026-11&driver_id='.$foreign->driver_id)
            ->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', (string) $last->id)
            ->assertJsonPath('data.0.service_date', '2026-11-30')
            ->assertJsonPath('data.1.id', (string) $first->id)
            ->assertJsonPath('data.1.service_date', '2026-11-01')
            ->assertJsonPath('meta.total', 2);
    }

    /** @param list<string> $expectedDates */
    #[DataProvider('historyStatuses')]
    public function test_status_filter_uses_completion_and_review_status_independently(string $status, array $expectedDates): void
    {
        $driver = Driver::factory()->create();
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-01', 'status' => 'pending_departure']);
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-02', 'status' => 'active', 'review_status' => 'needs_review']);
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-03', 'status' => 'completed']);
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-04', 'status' => 'completed', 'review_status' => 'needs_review']);
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-05', 'status' => 'completed', 'review_status' => 'verified']);
        WorkSession::factory()->create(['service_date' => '2026-11-06', 'status' => 'completed', 'review_status' => 'needs_review']);

        $this->actingAs($driver->user)->getJson('/api/v1/attendance/sessions?month=2026-11&status='.$status)
            ->assertOk()->assertJsonPath('data.*.service_date', $expectedDates)
            ->assertJsonPath('meta.total', count($expectedDates));
    }

    /** @return array<string, array{string, list<string>}> */
    public static function historyStatuses(): array
    {
        return [
            'pending includes both open phases' => ['pending', ['2026-11-02', '2026-11-01']],
            'completed includes every review state' => ['completed', ['2026-11-05', '2026-11-04', '2026-11-03']],
            'needs review includes open and completed' => ['needs_review', ['2026-11-04', '2026-11-02']],
        ];
    }

    public function test_pagination_counts_only_the_authenticated_drivers_records_matching_both_filters(): void
    {
        $driver = Driver::factory()->create();
        $first = WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-01', 'status' => 'completed']);
        $middle = WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-15', 'status' => 'completed']);
        $last = WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-30', 'status' => 'completed']);
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-21', 'status' => 'active']);
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-10-31', 'status' => 'completed']);
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-12-01', 'status' => 'completed']);
        WorkSession::factory()->create(['service_date' => '2026-11-20', 'status' => 'completed']);

        $this->actingAs($driver->user)->getJson('/api/v1/attendance/sessions?month=2026-11&status=completed&per_page=2')
            ->assertOk()->assertJsonPath('data.*.id', [(string) $last->id, (string) $middle->id])
            ->assertJsonPath('meta.total', 3)->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.current_page', 1)->assertJsonPath('meta.last_page', 2);
        $this->getJson('/api/v1/attendance/sessions?month=2026-11&status=completed&per_page=2&page=2')
            ->assertOk()->assertJsonPath('data.*.id', [(string) $first->id])
            ->assertJsonPath('meta.total', 3)->assertJsonPath('meta.current_page', 2);
    }

    public function test_month_without_matching_records_returns_an_empty_paginated_result(): void
    {
        $driver = Driver::factory()->create();
        WorkSession::factory()->for($driver)->create(['service_date' => '2026-10-31']);
        WorkSession::factory()->create(['service_date' => '2026-11-01']);

        $this->actingAs($driver->user)->getJson('/api/v1/attendance/sessions?month=2026-11')
            ->assertOk()->assertJsonPath('data', [])->assertJsonPath('meta.total', 0);
    }

    #[DataProvider('invalidFilters')]
    public function test_malformed_month_or_unsupported_status_returns_422(string $field, string $value): void
    {
        $driver = Driver::factory()->create();

        $this->actingAs($driver->user)->getJson('/api/v1/attendance/sessions?'.http_build_query([$field => $value]))
            ->assertUnprocessable()->assertJsonValidationErrors($field);
    }

    /** @return array<string, array{string, string}> */
    public static function invalidFilters(): array
    {
        return [
            'month beyond calendar' => ['month', '2026-13'],
            'month zero' => ['month', '2026-00'],
            'month missing padding' => ['month', '2026-1'],
            'full date instead of month' => ['month', '2026-11-01'],
            'invalid month text' => ['month', 'November'],
            'raw active state is not a history filter' => ['status', 'active'],
            'review status is not a completion filter' => ['status', 'verified'],
            'unknown status' => ['status', 'other'],
        ];
    }

    public function test_history_requires_authentication_and_returns_401_for_guests(): void
    {
        $this->getJson('/api/v1/attendance/sessions?month=2026-11')->assertUnauthorized();
    }

    public function test_passenger_cannot_read_driver_history_and_receives_403(): void
    {
        $actor = User::factory()->passenger()->create();

        $this->actingAs($actor)->getJson('/api/v1/attendance/sessions?month=2026-11')->assertForbidden();
    }

    public function test_create_matching_completed_session_today_returns_200_with_the_existing_id_without_mutation(): void
    {
        $session = WorkSession::factory()->create([
            'service_date' => '2026-11-23', 'status' => 'completed', 'lock_version' => 9,
            'recognized_start_at' => CarbonImmutable::parse('2026-11-23T05:30:00+07:00'),
            'recognized_end_at' => CarbonImmutable::parse('2026-11-23T19:00:00+07:00'),
        ]);
        $departure = WorkSessionService::factory()->for($session)->create();
        $before = $session->fresh()->getRawOriginal();

        $this->actingAs($session->driver->user)->postJson('/api/v1/attendance/sessions', [
            'passenger_id' => $departure->passenger_id, 'vehicle_id' => $departure->vehicle_id,
            'origin_type' => $departure->origin_type,
        ])->assertOk()->assertJsonPath('data.id', (string) $session->id)
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.lock_version', 9);

        $this->assertSame($before, $session->fresh()->getRawOriginal());
        $this->assertDatabaseCount('work_sessions', 1);
        $this->assertDatabaseCount('work_session_services', 1);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_create_resumes_the_oldest_open_service_date_even_if_a_newer_session_has_a_lower_id(): void
    {
        $driver = Driver::factory()->create();
        $newer = WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-22']);
        WorkSessionService::factory()->for($newer)->create();
        $older = WorkSession::factory()->for($driver)->create(['service_date' => '2026-11-21']);
        $departure = WorkSessionService::factory()->for($older)->create();

        $this->actingAs($driver->user)->postJson('/api/v1/attendance/sessions', [
            'passenger_id' => $departure->passenger_id, 'vehicle_id' => $departure->vehicle_id,
            'origin_type' => $departure->origin_type,
        ])->assertOk()->assertJsonPath('data.id', (string) $older->id)
            ->assertJsonPath('data.service_date', '2026-11-21');

        $this->assertDatabaseCount('work_sessions', 2);
        $this->assertDatabaseCount('work_session_services', 2);
        $this->assertDatabaseCount('audit_logs', 0);
    }
}
