<?php

namespace Tests\Feature\Ui;

use App\Models\Server;
use App\Models\ServerInventory;
use App\Models\User;
use App\Models\VulnerabilityFinding;
use App\Models\VulnerabilitySyncState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class VulnerabilitiesPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2027-01-02 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_guests_are_redirected_and_viewers_see_the_vulnerabilities_page_and_sidebar_link(): void
    {
        $server = $this->server();
        $this->completedInventory($server);

        $this->get('/vulnerabilities')->assertRedirect('/login');

        $viewer = User::factory()->create(['role' => 'viewer']);

        $this->actingAs($viewer)
            ->get(route('vulnerabilities.index'))
            ->assertOk()
            ->assertSee('Vulnerabilities')
            ->assertSee('href="'.route('vulnerabilities.index').'"', false)
            ->assertSee('aria-label="Vulnerabilities"', false)
            ->assertSee('href="'.route('servers.show', ['server' => $server, 'tab' => 'vulnerabilities']).'"', false)
            ->assertSee('caption class="sr-only">Server vulnerability overview', false);
    }

    public function test_fleet_summary_and_rows_show_findings_kev_and_highest_epss(): void
    {
        $server = $this->server([
            'name' => 'web-01',
            'hostname' => 'web-01.example.test',
            'os_name' => 'Ubuntu',
            'os_version' => '22.04',
        ]);
        $inventory = $this->completedInventory($server, [
            'os_id' => 'ubuntu',
            'os_version' => '22.04',
            'os_pretty_name' => 'Ubuntu 22.04.5 LTS',
        ]);

        $this->finding($server, $inventory, [
            'advisory_id' => 'USN-2026-0001',
            'cve_ids' => ['CVE-2026-0001'],
            'package_name' => 'openssl',
            'installed_version' => '3.0.2-0ubuntu1.15',
            'fixed_version' => '3.0.2-0ubuntu1.16',
            'severity_label' => 'critical',
            'cvss_score' => 9.8,
            'is_kev' => true,
            'epss_score' => 0.42,
            'epss_percentile' => 0.88,
        ]);
        $this->finding($server, $inventory, [
            'advisory_id' => 'USN-2026-0002',
            'cve_ids' => ['CVE-2026-0002'],
            'package_name' => 'curl',
            'installed_version' => '7.81.0-1ubuntu1.10',
            'severity_label' => 'medium',
            'cvss_score' => 5.3,
            'is_kev' => false,
            'epss_score' => 0.873,
            'epss_percentile' => 0.99,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('vulnerabilities.index'))
            ->assertOk()
            ->assertSeeInOrder(['Affected servers', '1'])
            ->assertSeeInOrder(['Known exploited', '1'])
            ->assertSeeInOrder(['Highest EPSS', '87.3%'])
            ->assertSee('web-01')
            ->assertSee('Ubuntu 22.04.5 LTS')
            ->assertSee('2')
            ->assertSee('Full')
            ->assertSee('Completed')
            ->assertDontSee('Clean');
    }

    public function test_summary_strip_uses_four_columns_and_server_rows_are_clickable(): void
    {
        $server = $this->server(['name' => 'click-01']);
        $this->completedInventory($server);

        $this->actingAs(User::factory()->create())
            ->get(route('vulnerabilities.index'))
            ->assertOk()
            ->assertSee('summary-strip--four', false)
            ->assertSee('row-link__target', false)
            ->assertSee('row-link', false);
    }

    public function test_completed_full_coverage_with_no_findings_is_clean(): void
    {
        $server = $this->server(['name' => 'clean-01']);
        $this->completedInventory($server, ['coverage' => 'full']);

        $this->actingAs(User::factory()->create())
            ->get(route('vulnerabilities.index'))
            ->assertOk()
            ->assertSee('clean-01')
            ->assertSee('Full')
            ->assertSee('Completed')
            ->assertSee('Clean');
    }

    public function test_limited_coverage_is_never_shown_as_clean(): void
    {
        $server = $this->server(['name' => 'limited-01']);
        $this->completedInventory($server, ['coverage' => 'limited', 'coverage_reason' => 'Skipped unsupported tests']);

        $this->actingAs(User::factory()->create())
            ->get(route('vulnerabilities.index'))
            ->assertOk()
            ->assertSee('limited-01')
            ->assertSee('Limited')
            ->assertSee('Completed')
            ->assertDontSee('Clean');
    }

    public function test_unsupported_coverage_is_never_shown_as_clean(): void
    {
        $server = $this->server(['name' => 'unsupported-01']);
        $this->completedInventory($server, ['coverage' => 'unsupported', 'coverage_reason' => 'Unknown distribution']);

        $this->actingAs(User::factory()->create())
            ->get(route('vulnerabilities.index'))
            ->assertOk()
            ->assertSee('unsupported-01')
            ->assertSee('Unsupported')
            ->assertSee('Completed')
            ->assertDontSee('Clean');
    }

    public function test_failed_scan_shows_the_error_and_is_never_shown_as_clean(): void
    {
        $server = $this->server(['name' => 'failed-01']);
        $this->completedInventory($server, [
            'scan_status' => 'failed',
            'scan_error' => 'OSV request failed',
            'scanned_at' => null,
            'coverage' => 'pending',
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('vulnerabilities.index'))
            ->assertOk()
            ->assertSee('failed-01')
            ->assertSee('Failed')
            ->assertSee('OSV request failed')
            ->assertDontSee('Clean');
    }

    public function test_server_without_inventory_shows_an_explicit_pending_state(): void
    {
        $this->server(['name' => 'awaiting-01']);

        $this->actingAs(User::factory()->create())
            ->get(route('vulnerabilities.index'))
            ->assertOk()
            ->assertSee('awaiting-01')
            ->assertSee('Awaiting inventory')
            ->assertDontSee('Clean');
    }

    public function test_feed_freshness_shows_last_success_and_failed_syncs(): void
    {
        $kev = VulnerabilitySyncState::query()->create([
            'source' => 'kev',
            'last_attempt_at' => now(),
            'last_success_at' => now()->subHours(2),
        ]);
        VulnerabilitySyncState::query()->create([
            'source' => 'epss',
            'last_attempt_at' => now(),
            'last_success_at' => null,
            'last_error' => 'EPSS feed failed',
        ]);
        VulnerabilitySyncState::query()->create([
            'source' => 'oval:cloudlinux:9',
            'last_attempt_at' => now(),
            'last_success_at' => now()->subDay(),
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('vulnerabilities.index'))
            ->assertOk()
            ->assertSee('Feed freshness')
            ->assertSee('CISA KEV')
            ->assertSee('EPSS')
            ->assertSee('CloudLinux OVAL')
            ->assertSee($kev->last_success_at->diffForHumans())
            ->assertSee('Last sync failed')
            ->assertSee('1 day ago');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function server(array $attributes = []): Server
    {
        return Server::query()->create(array_merge([
            'name' => 'server-'.strtolower((string) str()->ulid()),
            'hostname' => 'agent.example.test',
            'server_type' => 'Web',
            'alerts_enabled' => true,
            'notes' => null,
            'interval_seconds' => 60,
            'health' => 'unknown',
            'issue_codes' => [],
            'is_active' => true,
            'last_seen_at' => null,
            'stale_after' => null,
            'offline_after' => null,
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function completedInventory(Server $server, array $attributes = []): ServerInventory
    {
        return ServerInventory::query()->create(array_merge([
            'server_id' => $server->getKey(),
            'hash' => str_repeat('a', 64),
            'os_id' => 'ubuntu',
            'os_id_like' => 'debian',
            'os_version' => '22.04',
            'os_codename' => 'jammy',
            'os_pretty_name' => 'Ubuntu 22.04.5 LTS',
            'arch' => 'x86_64',
            'package_manager' => 'dpkg',
            'ecosystem' => 'Ubuntu:22.04',
            'coverage' => 'full',
            'coverage_reason' => null,
            'package_count' => 1,
            'collected_at' => now()->subHour(),
            'received_at' => now()->subHour(),
            'scan_status' => 'completed',
            'scan_error' => null,
            'scanned_at' => now()->subMinutes(30),
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function finding(Server $server, ServerInventory $inventory, array $attributes = []): VulnerabilityFinding
    {
        return VulnerabilityFinding::query()->create(array_merge([
            'server_id' => $server->getKey(),
            'server_inventory_id' => $inventory->getKey(),
            'advisory_id' => 'ALSA-2026:0001',
            'package_name' => 'openssl',
            'installed_version' => '1:3.0.1-40.el9',
            'fixed_version' => '1:3.0.1-41.el9',
            'cve_ids' => [],
            'severity_label' => 'high',
            'cvss_score' => 7.5,
            'is_kev' => false,
            'epss_score' => null,
            'epss_percentile' => null,
        ], $attributes));
    }
}
