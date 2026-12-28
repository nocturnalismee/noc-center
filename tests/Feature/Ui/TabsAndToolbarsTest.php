<?php

namespace Tests\Feature\Ui;

use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TabsAndToolbarsTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_table_has_status_tabs_and_a_separate_filter_toolbar(): void
    {
        $user = User::factory()->create();

        $html = $this->actingAs($user)->get('/servers')->assertOk()->getContent();

        $this->assertSame(1, preg_match_all('/data-tabs(?=[\s>])/', $html));
        $this->assertStringContainsString('aria-label="Filter servers by status"', $html);
        $this->assertStringContainsString('data-tab-indicator', $html);
        $this->assertStringContainsString('data-table-toolbar', $html);
        preg_match('/<nav[^>]*data-tabs[^>]*>(.*?)<\/nav>/s', $html, $nav);
        $this->assertStringNotContainsString('<select', $nav[1] ?? '');
        $this->assertMatchesRegularExpression('/data-table-toolbar.*?id="server-search"/s', $html);
    }

    public function test_alert_status_tabs_expose_pressed_state_and_filters_live_outside_the_tabs(): void
    {
        $user = User::factory()->create();

        $html = $this->actingAs($user)->get('/alerts')->assertOk()->getContent();

        $this->assertSame(1, preg_match_all('/data-tabs(?=[\s>])/', $html));
        $this->assertStringContainsString('aria-pressed="true"', $html);
        $this->assertStringContainsString('data-table-toolbar', $html);
        preg_match('/<nav[^>]*data-tabs[^>]*>(.*?)<\/nav>/s', $html, $nav);
        $this->assertStringNotContainsString('<select', $nav[1] ?? '');
        $this->assertMatchesRegularExpression('/data-table-toolbar.*?<select/s', $html);
    }

    public function test_settings_navigation_uses_one_tab_strip_and_marks_the_current_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $html = $this->actingAs($admin)->get('/settings/profile')->assertOk()->getContent();

        $this->assertStringContainsString('aria-label="Settings sections"', $html);
        $this->assertStringContainsString('data-tabs', $html);
        $this->assertMatchesRegularExpression('/href="'.preg_quote(route('settings.profile'), '/').'"[^>]*aria-current="page"/s', $html);
    }

    public function test_server_detail_and_performance_range_each_use_one_tab_strip(): void
    {
        $user = User::factory()->create();
        $server = Server::query()->create([
            'name' => 'web-01',
            'hostname' => 'web-01.example.test',
            'health' => 'ok',
            'issue_codes' => [],
            'is_active' => true,
            'interval_seconds' => 60,
        ]);

        $overview = $this->actingAs($user)->get(route('servers.show', $server))->assertOk()->getContent();
        $this->assertSame(1, preg_match_all('/data-tabs(?=[\s>])/', $overview));
        $this->assertStringContainsString('aria-label="Server sections"', $overview);

        $performance = $this->actingAs($user)->get(route('servers.show', ['server' => $server, 'tab' => 'performance']))->assertOk()->getContent();
        $this->assertSame(2, preg_match_all('/data-tabs(?=[\s>])/', $performance));
        $this->assertStringContainsString('aria-label="Time range"', $performance);
        $this->assertMatchesRegularExpression('/href="[^"]*range=24h"[^>]*aria-current="page"/s', $performance);
    }
}
