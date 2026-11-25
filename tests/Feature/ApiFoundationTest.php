<?php

namespace Tests\Feature;

use Carbon\CarbonImmutable;
use Tests\TestCase;

class ApiFoundationTest extends TestCase
{
    public function test_status_reports_server_time_without_reading_the_database(): void
    {
        $this->travelTo(new CarbonImmutable('2026-11-22T03:00:00.123456Z'));
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => database_path('__status_without_database__/missing.sqlite'),
        ]);

        $this->getJson('/api/v1/status')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['data' => [
                'application' => 'AST DriveHub',
                'api_version' => 'v1',
                'server_time' => '2026-11-22T03:00:00.123456Z',
                'service_timezone' => 'Asia/Jakarta',
                'sync_protocol_version' => 1,
            ]]);
    }

    public function test_business_sync_and_login_are_not_exposed_before_their_implementation_stage(): void
    {
        $this->postJson('/api/v1/sync', [])->assertNotFound();
        $this->postJson('/api/v1/sync/events', [])->assertNotFound();
        $this->postJson('/api/v1/login', [])->assertNotFound();
    }
}
