<?php

namespace Tests\Feature\Vulnerabilities;

use App\Models\EpssScore;
use App\Models\KevEntry;
use App\Models\OvalDefinition;
use App\Models\OvalFeed;
use App\Models\Server;
use App\Models\ServerInventory;
use App\Models\VulnerabilityAdvisory;
use App\Models\VulnerabilityAdvisoryCve;
use App\Models\VulnerabilityFinding;
use App\Models\VulnerabilitySyncState;
use App\Services\Vulnerabilities\EpssFeedSynchronizer;
use App\Services\Vulnerabilities\FindingEnricher;
use App\Services\Vulnerabilities\KevFeedSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class FeedSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_kev_sync_replaces_snapshot_and_records_state(): void
    {
        KevEntry::query()->create([
            'cve_id' => 'CVE-2020-0001',
            'vendor_project' => 'Old',
            'product' => 'Old',
            'vulnerability_name' => 'Old',
            'known_ransomware_campaign_use' => false,
        ]);

        Http::fake([
            '*' => Http::response([
                'catalogVersion' => '2026.01.02',
                'dateReleased' => '2026-01-02T00:00:00Z',
                'count' => 1,
                'vulnerabilities' => [[
                    'cveID' => 'CVE-2024-1234',
                    'vendorProject' => 'Acme',
                    'product' => 'Widget',
                    'vulnerabilityName' => 'Acme Widget RCE',
                    'dateAdded' => '2024-01-02',
                    'shortDescription' => 'Remote code execution',
                    'requiredAction' => 'Apply updates',
                    'dueDate' => '2024-02-02',
                    'knownRansomwareCampaignUse' => 'Known',
                    'notes' => 'Note',
                ]],
            ], 200),
        ]);

        $count = app(KevFeedSynchronizer::class)->sync();

        $this->assertSame(1, $count);
        $this->assertDatabaseMissing('kev_entries', ['cve_id' => 'CVE-2020-0001']);
        $this->assertDatabaseHas('kev_entries', [
            'cve_id' => 'CVE-2024-1234',
            'vendor_project' => 'Acme',
            'product' => 'Widget',
            'known_ransomware_campaign_use' => true,
            'due_date' => '2024-02-02',
        ]);

        $state = VulnerabilitySyncState::query()->findOrFail('kev');
        $this->assertNotNull($state->last_success_at);
        $this->assertNull($state->last_error);
        $this->assertSame(1, $state->meta['count']);
    }

    public function test_kev_feed_falls_back_to_official_mirror_when_cisa_returns_403(): void
    {
        $primary = (string) config('vulnerabilities.feeds.kev_url');
        $fallback = (string) config('vulnerabilities.feeds.kev_fallback_url');
        $this->assertNotSame('', $fallback);

        Http::fake([
            $primary => Http::response('Access Denied', 403),
            $fallback => Http::response($this->kevPayload(), 200),
        ]);

        $count = app(KevFeedSynchronizer::class)->sync();

        $this->assertSame(1, $count);
        $this->assertDatabaseHas('kev_entries', ['cve_id' => 'CVE-2026-1001']);
        $state = VulnerabilitySyncState::query()->findOrFail('kev');
        $this->assertNull($state->last_error);
        $this->assertSame($fallback, $state->meta['source_url']);
    }

    public function test_kev_feed_falls_back_when_primary_payload_is_malformed(): void
    {
        $primary = (string) config('vulnerabilities.feeds.kev_url');
        $fallback = (string) config('vulnerabilities.feeds.kev_fallback_url');

        Http::fake([
            $primary => Http::response('{not valid json', 200),
            $fallback => Http::response($this->kevPayload(), 200),
        ]);

        $count = app(KevFeedSynchronizer::class)->sync();

        $this->assertSame(1, $count);
        $this->assertDatabaseHas('kev_entries', ['cve_id' => 'CVE-2026-1001']);
    }

    public function test_kev_failure_preserves_previous_snapshot_and_records_error(): void
    {
        KevEntry::query()->create([
            'cve_id' => 'CVE-2023-0001',
            'vendor_project' => 'Acme',
            'product' => 'Widget',
            'vulnerability_name' => 'Keep me',
            'known_ransomware_campaign_use' => false,
        ]);
        $previousSuccess = now()->subDay()->startOfSecond();
        VulnerabilitySyncState::query()->create([
            'source' => 'kev',
            'last_success_at' => $previousSuccess,
        ]);

        Http::fake(['*' => Http::response('{not valid json', 200, ['Content-Type' => 'application/json'])]);

        try {
            app(KevFeedSynchronizer::class)->sync();
            $this->fail('Malformed KEV feed should throw.');
        } catch (RuntimeException) {
            // Expected.
        }

        $this->assertDatabaseHas('kev_entries', [
            'cve_id' => 'CVE-2023-0001',
            'vulnerability_name' => 'Keep me',
        ]);
        $state = VulnerabilitySyncState::query()->findOrFail('kev');
        $this->assertNotNull($state->last_error);
        $this->assertTrue($state->last_success_at->equalTo($previousSuccess));
    }

    public function test_epss_sync_parses_gzip_and_stores_only_relevant_cves(): void
    {
        $advisory = VulnerabilityAdvisory::query()->create([
            'advisory_id' => 'USN-2026-1',
            'title' => 'OpenSSL update',
            'description' => 'Test',
            'severity' => 'high',
            'cvss_score' => 8.1,
            'cve_ids' => ['CVE-2026-0001'],
            'references' => [],
            'raw' => [],
            'fetched_at' => now(),
        ]);
        VulnerabilityAdvisoryCve::query()->create([
            'advisory_id' => $advisory->advisory_id,
            'cve_id' => 'CVE-2026-0001',
        ]);

        $csv = "#model_version:v2026.01.01,score_date:2026-01-02T00:00:00+0000\n"
            ."cve,epss,percentile\n"
            ."CVE-2026-0001,0.87432,0.99\n"
            ."CVE-2026-9999,0.50000,0.80\n";
        Http::fake([
            '*' => Http::response(gzencode($csv), 200, ['Content-Encoding' => 'gzip']),
        ]);

        $count = app(EpssFeedSynchronizer::class)->sync();

        $this->assertSame(1, $count);
        $this->assertDatabaseCount('epss_scores', 1);
        $score = EpssScore::query()->findOrFail('CVE-2026-0001');
        $this->assertEqualsWithDelta(0.87432, $score->score, 0.00001);
        $this->assertEqualsWithDelta(0.99, $score->percentile, 0.00001);
        $this->assertSame('2026-01-02', $score->score_date->toDateString());
        $this->assertSame('v2026.01.01', $score->model_version);

        $state = VulnerabilitySyncState::query()->findOrFail('epss');
        $this->assertNotNull($state->last_success_at);
        $this->assertNull($state->last_error);
        $this->assertSame(1, $state->meta['count']);
        $this->assertSame('v2026.01.01', $state->meta['model_version']);
    }

    public function test_epss_sync_includes_cves_from_oval_definitions(): void
    {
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
            'title' => 'OVAL issue',
            'cve_ids' => ['CVE-2026-7777'],
            'references' => [],
            'criteria' => [],
            'skipped' => false,
        ]);

        $csv = "#model_version:v2026.01.01,score_date:2026-01-02T00:00:00+0000\n"
            ."cve,epss,percentile\n"
            ."CVE-2026-7777,0.42000,0.95\n";
        Http::fake([
            '*' => Http::response(gzencode($csv), 200, ['Content-Encoding' => 'gzip']),
        ]);

        $count = app(EpssFeedSynchronizer::class)->sync();

        $this->assertSame(1, $count);
        $this->assertDatabaseHas('epss_scores', ['cve_id' => 'CVE-2026-7777']);
    }

    public function test_malformed_epss_feed_preserves_previous_scores(): void
    {
        EpssScore::query()->create([
            'cve_id' => 'CVE-2026-0001',
            'score' => 0.42,
            'percentile' => 0.9,
            'score_date' => '2026-01-01',
            'model_version' => 'v2025.12.31',
            'synced_at' => now()->subDay(),
        ]);
        VulnerabilitySyncState::query()->create([
            'source' => 'epss',
            'last_success_at' => now()->subDay()->startOfSecond(),
        ]);

        Http::fake(['*' => Http::response("not,a,valid\nfeed", 200)]);

        try {
            app(EpssFeedSynchronizer::class)->sync();
            $this->fail('Malformed EPSS feed should throw.');
        } catch (RuntimeException) {
            // Expected.
        }

        $this->assertDatabaseHas('epss_scores', [
            'cve_id' => 'CVE-2026-0001',
            'score' => 0.42,
        ]);
        $state = VulnerabilitySyncState::query()->findOrFail('epss');
        $this->assertNotNull($state->last_error);
        $this->assertNotNull($state->last_success_at);
    }

    public function test_finding_enricher_uses_any_kev_cve_and_highest_epss(): void
    {
        $server = Server::query()->create([
            'name' => 'web-01',
            'hostname' => 'web-01.example.test',
        ]);
        $inventory = ServerInventory::query()->create([
            'server_id' => $server->id,
            'hash' => str_repeat('a', 64),
            'os_id' => 'ubuntu',
            'os_version' => '22.04',
            'arch' => 'x86_64',
            'package_manager' => 'dpkg',
            'ecosystem' => 'Ubuntu:22.04',
            'coverage' => 'full',
            'package_count' => 1,
            'collected_at' => now(),
            'received_at' => now(),
            'scan_status' => 'completed',
            'scanned_at' => now(),
        ]);
        $finding = VulnerabilityFinding::query()->create([
            'server_id' => $server->id,
            'server_inventory_id' => $inventory->id,
            'advisory_id' => 'USN-2026-1',
            'package_name' => 'openssl',
            'installed_version' => '3.0.2-0ubuntu1.15',
            'cve_ids' => ['CVE-2026-0001', 'CVE-2026-0002'],
            'is_kev' => false,
        ]);
        KevEntry::query()->create([
            'cve_id' => 'CVE-2026-0002',
            'vendor_project' => 'Acme',
            'product' => 'Widget',
            'vulnerability_name' => 'Known exploited',
            'known_ransomware_campaign_use' => false,
        ]);
        EpssScore::query()->create([
            'cve_id' => 'CVE-2026-0001',
            'score' => 0.31,
            'percentile' => 0.8,
            'score_date' => '2026-01-02',
            'model_version' => 'v1',
            'synced_at' => now(),
        ]);
        EpssScore::query()->create([
            'cve_id' => 'CVE-2026-0002',
            'score' => 0.72,
            'percentile' => 0.95,
            'score_date' => '2026-01-02',
            'model_version' => 'v1',
            'synced_at' => now(),
        ]);

        app(FindingEnricher::class)->refreshAll();

        $finding->refresh();
        $this->assertTrue($finding->is_kev);
        $this->assertEqualsWithDelta(0.72, $finding->epss_score, 0.00001);
        $this->assertEqualsWithDelta(0.95, $finding->epss_percentile, 0.00001);
    }

    /**
     * @return array<string, mixed>
     */
    private function kevPayload(): array
    {
        return [
            'catalogVersion' => '2026.02.01',
            'dateReleased' => '2026-02-01T00:00:00Z',
            'count' => 1,
            'vulnerabilities' => [[
                'cveID' => 'CVE-2026-1001',
                'vendorProject' => 'Acme',
                'product' => 'Widget',
                'vulnerabilityName' => 'Acme Widget RCE',
                'dateAdded' => '2026-01-15',
                'shortDescription' => 'Remote code execution',
                'requiredAction' => 'Apply updates',
                'dueDate' => '2026-02-05',
                'knownRansomwareCampaignUse' => 'Known',
                'notes' => 'Mirror test',
            ]],
        ];
    }
}
