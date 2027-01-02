<?php

namespace Tests\Feature\Ui;

use App\Models\OvalDefinition;
use App\Models\OvalFeed;
use App\Models\Server;
use App\Models\ServerInventory;
use App\Models\User;
use App\Models\VulnerabilityAdvisory;
use App\Models\VulnerabilityFinding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ServerVulnerabilitiesTabTest extends TestCase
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

    public function test_server_has_a_vulnerabilities_tab_and_without_inventory_shows_an_explicit_state(): void
    {
        $server = $this->server();
        $viewer = User::factory()->create(['role' => 'viewer']);

        $this->actingAs($viewer)
            ->get(route('servers.show', ['server' => $server, 'tab' => 'vulnerabilities']))
            ->assertOk()
            ->assertSee('Vulnerabilities')
            ->assertSee(route('servers.show', ['server' => $server, 'tab' => 'vulnerabilities']), false)
            ->assertSee('Awaiting inventory')
            ->assertDontSee('No known vulnerabilities');
    }

    public function test_findings_are_sorted_by_priority_and_show_details_and_safe_references(): void
    {
        $server = $this->server();
        $inventory = $this->inventory($server, [
            'scan_status' => 'completed',
            'coverage' => 'full',
            'scanned_at' => now()->subMinutes(20),
        ]);

        $this->advisory('ADV-HIGH', 'Title for high issue', ['https://example.test/advisory', 'javascript:alert(1)']);
        $this->advisory('ADV-KEV', 'Title for exploited issue', []);
        $this->advisory('ADV-LOW', 'Title for low issue', []);

        $this->finding($server, $inventory, [
            'advisory_id' => 'ADV-LOW',
            'package_name' => 'pkg-low',
            'installed_version' => '1.0.0',
            'fixed_version' => '1.0.1',
            'cve_ids' => ['CVE-2026-0003'],
            'severity_label' => 'low',
            'cvss_score' => 3.1,
            'is_kev' => false,
            'epss_score' => 0.1,
        ]);
        $this->finding($server, $inventory, [
            'advisory_id' => 'ADV-HIGH',
            'package_name' => 'pkg-high',
            'installed_version' => '2.0.0',
            'fixed_version' => '2.0.1',
            'cve_ids' => ['CVE-2026-0002'],
            'severity_label' => 'high',
            'cvss_score' => 9.8,
            'is_kev' => false,
            'epss_score' => 0.85,
        ]);
        $this->finding($server, $inventory, [
            'advisory_id' => 'ADV-KEV',
            'package_name' => 'pkg-kev',
            'installed_version' => '3.0.0',
            'fixed_version' => null,
            'cve_ids' => ['CVE-2026-0001'],
            'severity_label' => 'medium',
            'cvss_score' => 5.0,
            'is_kev' => true,
            'epss_score' => 0.01,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('servers.show', ['server' => $server, 'tab' => 'vulnerabilities']))
            ->assertOk()
            ->assertSee('Server vulnerabilities')
            ->assertSeeInOrder(['pkg-kev', 'pkg-high', 'pkg-low'])
            ->assertSee('KEV')
            ->assertSee('CVE-2026-0001')
            ->assertSee('ADV-KEV')
            ->assertSee('Title for exploited issue')
            ->assertSee('No fix listed')
            ->assertSee('85.0%')
            ->assertSee('9.8')
            ->assertSee('High')
            ->assertSee('href="https://example.test/advisory"', false)
            ->assertSee('rel="noopener noreferrer"', false)
            ->assertDontSee('javascript:alert', false);
    }

    public function test_oval_finding_uses_definition_title_and_safe_references_when_no_advisory_row_exists(): void
    {
        $server = $this->server();
        $inventory = $this->inventory($server, [
            'os_id' => 'cloudlinux',
            'os_pretty_name' => 'CloudLinux 9',
            'scan_status' => 'completed',
            'coverage' => 'limited',
            'coverage_reason' => 'Some OVAL definitions use unsupported tests.',
            'scanned_at' => now()->subMinutes(20),
        ]);
        $feed = OvalFeed::query()->create([
            'family' => 'cloudlinux',
            'major' => 9,
            'schema_version' => '5.10',
            'definition_count' => 1,
            'skipped_count' => 0,
            'skipped_reasons' => [],
            'synced_at' => now(),
            'active' => true,
        ]);
        OvalDefinition::query()->create([
            'oval_feed_id' => $feed->id,
            'definition_id' => 'oval:org.cloudlinux.clsa:def:2026130001',
            'advisory_id' => 'CLSA-2026:130001',
            'title' => 'CLSA-2026:130001: openssl security update (Important)',
            'description' => 'openssl security update',
            'severity' => 'high',
            'cvss_score' => 8.1,
            'cve_ids' => ['CVE-2026-1301'],
            'references' => [
                ['id' => 'CVE-2026-1301', 'source' => 'CVE', 'url' => 'https://example.test/oval-ref'],
                ['id' => 'bad', 'source' => 'CVE', 'url' => 'javascript:alert(1)'],
            ],
            'criteria' => [],
            'skipped' => false,
        ]);
        $this->finding($server, $inventory, [
            'advisory_id' => 'CLSA-2026:130001',
            'package_name' => 'openssl',
            'installed_version' => '1:3.0.1-40.el9',
            'cve_ids' => ['CVE-2026-1301'],
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('servers.show', ['server' => $server, 'tab' => 'vulnerabilities']))
            ->assertOk()
            ->assertSee('CLSA-2026:130001: openssl security update (Important)')
            ->assertSee('href="https://example.test/oval-ref"', false)
            ->assertDontSee('javascript:alert', false);
    }

    public function test_completed_full_scan_without_findings_has_a_clean_state(): void
    {
        $server = $this->server();
        $this->inventory($server, [
            'scan_status' => 'completed',
            'coverage' => 'full',
            'scanned_at' => now()->subMinutes(20),
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('servers.show', ['server' => $server, 'tab' => 'vulnerabilities']))
            ->assertOk()
            ->assertSee('No known vulnerabilities')
            ->assertSee('Full');
    }

    public function test_limited_coverage_without_findings_never_shows_clean(): void
    {
        $server = $this->server();
        $this->inventory($server, [
            'scan_status' => 'completed',
            'coverage' => 'limited',
            'coverage_reason' => 'Some OVAL definitions use unsupported tests.',
            'scanned_at' => now()->subMinutes(20),
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('servers.show', ['server' => $server, 'tab' => 'vulnerabilities']))
            ->assertOk()
            ->assertSee('Limited coverage')
            ->assertSee('Some OVAL definitions use unsupported tests.')
            ->assertDontSee('No known vulnerabilities');
    }

    public function test_failed_scan_shows_the_error_and_keeps_previous_completed_findings(): void
    {
        $server = $this->server();
        $completed = $this->inventory($server, [
            'hash' => str_repeat('b', 64),
            'received_at' => now()->subHours(2),
            'scan_status' => 'completed',
            'coverage' => 'full',
            'scanned_at' => now()->subHours(2),
        ]);
        $this->advisory('ADV-OLD', 'Old issue');
        $this->finding($server, $completed, [
            'advisory_id' => 'ADV-OLD',
            'package_name' => 'pkg-old',
            'installed_version' => '1.0.0',
            'cve_ids' => ['CVE-2025-9999'],
        ]);

        $this->inventory($server, [
            'hash' => str_repeat('c', 64),
            'received_at' => now()->subMinutes(10),
            'scan_status' => 'failed',
            'scan_error' => 'OSV querybatch returned HTTP 500',
            'coverage' => 'pending',
            'scanned_at' => null,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('servers.show', ['server' => $server, 'tab' => 'vulnerabilities']))
            ->assertOk()
            ->assertSee('Scan failed')
            ->assertSee('OSV querybatch returned HTTP 500')
            ->assertSee('pkg-old')
            ->assertSee('CVE-2025-9999')
            ->assertDontSee('No known vulnerabilities');
    }

    public function test_pending_scan_shows_pending_notice(): void
    {
        $server = $this->server();
        $this->inventory($server, [
            'scan_status' => 'pending',
            'coverage' => 'pending',
            'scanned_at' => null,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('servers.show', ['server' => $server, 'tab' => 'vulnerabilities']))
            ->assertOk()
            ->assertSee('Scan pending')
            ->assertDontSee('No known vulnerabilities');
    }

    public function test_references_are_collapsed_and_large_finding_lists_are_paginated(): void
    {
        $server = $this->server();
        $inventory = $this->inventory($server, [
            'scan_status' => 'completed',
            'coverage' => 'full',
            'scanned_at' => now()->subMinutes(20),
        ]);
        $this->advisory('AAA-REF', 'Advisory with references', ['https://example.test/one']);

        for ($i = 1; $i <= 30; $i++) {
            $package = sprintf('pkg-page-%02d', $i);
            $this->finding($server, $inventory, [
                'advisory_id' => $i === 1 ? 'AAA-REF' : sprintf('ADV-PAGE-%02d', $i),
                'package_name' => $package,
                'installed_version' => '1.0.0',
                'fixed_version' => '1.0.1',
                'cve_ids' => [],
            ]);
        }

        $this->actingAs(User::factory()->create())
            ->get(route('servers.show', ['server' => $server, 'tab' => 'vulnerabilities']))
            ->assertOk()
            ->assertSee('References (1)')
            ->assertSee('<details', false)
            ->assertSee('href="https://example.test/one"', false)
            ->assertSee('Showing 1–25 of 30')
            ->assertSee('pkg-page-01')
            ->assertSee('pkg-page-25')
            ->assertDontSee('pkg-page-30');

        $this->actingAs(User::factory()->create())
            ->get(route('servers.show', ['server' => $server, 'tab' => 'vulnerabilities', 'page' => 2]))
            ->assertOk()
            ->assertSee('Showing 26–30 of 30')
            ->assertSee('pkg-page-26')
            ->assertSee('pkg-page-30')
            ->assertDontSee('pkg-page-01');
    }

    public function test_unsupported_coverage_shows_reason_and_no_clean_state(): void
    {
        $server = $this->server();
        $this->inventory($server, [
            'scan_status' => 'completed',
            'coverage' => 'unsupported',
            'coverage_reason' => 'This distribution is not supported by OSV.',
            'scanned_at' => now()->subMinutes(20),
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('servers.show', ['server' => $server, 'tab' => 'vulnerabilities']))
            ->assertOk()
            ->assertSee('Coverage unsupported')
            ->assertSee('This distribution is not supported by OSV.')
            ->assertDontSee('No known vulnerabilities');
    }

    public function test_findings_are_grouped_by_advisory_with_affected_packages(): void
    {
        $server = $this->server();
        $inventory = $this->inventory($server, [
            'scan_status' => 'completed',
            'coverage' => 'full',
            'scanned_at' => now()->subMinutes(20),
        ]);
        $this->advisory('ADV-KERNEL', 'Kernel security update', ['https://example.test/kernel']);
        $this->advisory('ADV-OTHER', 'Other package advisory', []);

        foreach (['kernel-core', 'kernel-devel'] as $package) {
            $this->finding($server, $inventory, [
                'advisory_id' => 'ADV-KERNEL',
                'package_name' => $package,
                'installed_version' => '5.14.0-362.el9',
                'fixed_version' => '5.14.0-427.el9',
                'cve_ids' => ['CVE-2026-4000'],
            ]);
        }
        $this->finding($server, $inventory, [
            'advisory_id' => 'ADV-OTHER',
            'package_name' => 'openssl',
            'installed_version' => '1:3.0.1-40.el9',
            'fixed_version' => '1:3.0.1-41.el9',
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('servers.show', ['server' => $server, 'tab' => 'vulnerabilities']))
            ->assertOk()
            ->assertSee('Affected packages')
            ->assertSee('kernel-core')
            ->assertSee('kernel-devel')
            ->assertSee('5.14.0-362.el9')
            ->assertSee('5.14.0-427.el9')
            ->assertSee('ADV-OTHER');

        $this->assertSame(1, substr_count($response->getContent(), 'ADV-KERNEL'));
    }

    public function test_long_cve_list_is_collapsed_in_grouped_findings(): void
    {
        $server = $this->server();
        $inventory = $this->inventory($server, [
            'scan_status' => 'completed',
            'coverage' => 'full',
            'scanned_at' => now()->subMinutes(20),
        ]);
        $this->advisory('ADV-CVES', 'Kernel security update');

        $cves = array_map(fn (int $i): string => sprintf('CVE-2026-%04d', $i), range(1, 12));
        $this->finding($server, $inventory, [
            'advisory_id' => 'ADV-CVES',
            'package_name' => 'kernel-core',
            'cve_ids' => $cves,
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('servers.show', ['server' => $server, 'tab' => 'vulnerabilities']))
            ->assertOk()
            ->assertSee('CVEs (12)', false)
            ->assertSee('<details', false)
            ->assertSee('vulnerability-cves', false);

        $content = $response->getContent();
        $this->assertStringContainsString('CVE-2026-0001', $content);
        $this->assertStringContainsString('CVE-2026-0012', $content);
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
    private function inventory(Server $server, array $attributes = []): ServerInventory
    {
        return ServerInventory::query()->create(array_merge([
            'server_id' => $server->getKey(),
            'hash' => str_repeat('a', 64),
            'os_id' => 'almalinux',
            'os_id_like' => 'rhel centos fedora',
            'os_version' => '9.4',
            'os_codename' => null,
            'os_pretty_name' => 'AlmaLinux 9.4',
            'arch' => 'x86_64',
            'package_manager' => 'rpm',
            'ecosystem' => 'AlmaLinux:9',
            'coverage' => 'full',
            'coverage_reason' => null,
            'package_count' => 10,
            'collected_at' => now()->subHour(),
            'received_at' => now()->subHour(),
            'scan_status' => 'completed',
            'scan_error' => null,
            'scanned_at' => now()->subMinutes(30),
        ], $attributes));
    }

    /**
     * @param  list<string>  $references
     */
    private function advisory(string $advisoryId, string $title, array $references = []): VulnerabilityAdvisory
    {
        return VulnerabilityAdvisory::query()->create([
            'advisory_id' => $advisoryId,
            'title' => $title,
            'description' => $title,
            'severity' => 'high',
            'cvss_score' => 8.0,
            'cve_ids' => [],
            'references' => $references,
            'raw' => [],
            'modified_at' => now(),
            'fetched_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function finding(Server $server, ServerInventory $inventory, array $attributes = []): VulnerabilityFinding
    {
        return VulnerabilityFinding::query()->create(array_merge([
            'server_id' => $server->getKey(),
            'server_inventory_id' => $inventory->getKey(),
            'advisory_id' => 'ADV-1',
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
