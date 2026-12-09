<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UiMobileFoundationTest extends TestCase
{
    public function test_mobile_ui_entry_and_deep_links_render_without_database_queries_or_operational_session(): void
    {
        $this->withoutVite();
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        foreach (['/ui-mobile', '/ui-mobile/login', '/ui-mobile/driver', '/ui-mobile/driver/service', '/ui-mobile/driver/history', '/ui-mobile/driver/account', '/ui-mobile/user', '/ui-mobile/user/history', '/ui-mobile/user/account'] as $path) {
            $this->get($path)->assertOk()->assertViewIs('ui-mobile')->assertSee('id="ui-mobile-app"', false)->assertDontSee('id="app"', false)->assertCookieMissing(config('session.cookie'));
        }

        $this->assertSame([], $queries);
    }

    public function test_preview_does_not_open_existing_portals_or_operational_api_for_guests(): void
    {
        $this->withoutVite();
        $this->get('/ui-mobile/driver')->assertOk();
        $this->get('/driver')->assertRedirect(route('login', ['next' => '/driver']));
        $this->get('/driver/beranda')->assertRedirect(route('login', ['next' => '/driver/beranda']));
        $this->get('/driver/layanan')->assertRedirect(route('login', ['next' => '/driver/layanan']));
        $this->get('/user')->assertRedirect(route('login', ['next' => '/user']));
        $this->get('/user/beranda')->assertRedirect(route('login', ['next' => '/user/beranda']));
        $this->getJson('/api/v1/portal/overview')->assertUnauthorized();
    }

    public function test_ui_namespace_does_not_accept_business_writes(): void
    {
        $this->postJson('/ui-mobile/driver', ['role' => 'it'])->assertMethodNotAllowed();
        $this->postJson('/ui-mobile/api/clock-in', [])->assertMethodNotAllowed();
    }

    public function test_preview_routes_return_not_found_in_production(): void
    {
        $this->withoutVite();
        $this->app['env'] = 'production';

        foreach (['/ui-mobile', '/ui-mobile/login', '/ui-mobile/driver', '/ui-mobile/user/account'] as $path) {
            $this->get($path)->assertNotFound();
        }
    }
}
