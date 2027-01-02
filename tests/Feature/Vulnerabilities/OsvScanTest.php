<?php

namespace Tests\Feature\Vulnerabilities;

use App\Jobs\ScanServerInventory;
use App\Models\OsvQueryCache;
use App\Models\Server;
use App\Models\ServerInventory;
use App\Models\ServerPackage;
use App\Models\VulnerabilityAdvisory;
use App\Models\VulnerabilityFinding;
use App\Services\Vulnerabilities\FindingEnricher;
use App\Services\Vulnerabilities\OsvScanner;
use App\Services\Vulnerabilities\ScanRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class OsvScanTest extends TestCase
{
    use RefreshDatabase;

    private function inventory(array $overrides = [], array $packages = []): ServerInventory
    {
        $server = Server::query()->create([
            'name' => 'web-01',
            'hostname' => 'web-01.example.test',
        ]);

        $inventory = ServerInventory::query()->create(array_merge([
            'server_id' => $server->id,
            'hash' => str_repeat('a', 64),
            'os_id' => 'almalinux',
            'os_id_like' => 'rhel centos fedora',
            'os_version' => '9',
            'os_pretty_name' => 'AlmaLinux 9',
            'arch' => 'x86_64',
            'package_manager' => 'rpm',
            'ecosystem' => 'AlmaLinux:9',
            'coverage' => 'full',
            'package_count' => count($packages),
            'collected_at' => now(),
            'received_at' => now(),
            'scan_status' => 'pending',
        ], $overrides));

        foreach ($packages as $package) {
            ServerPackage::query()->create(array_merge([
                'server_inventory_id' => $inventory->id,
                'name' => 'openssl',
                'version' => '1:3.0.1-40.el9',
                'arch' => 'x86_64',
            ], $package));
        }

        return $inventory;
    }

    private function advisory(string $id = 'ALSA-2024:0001', array $overrides = []): array
    {
        return array_merge([
            'id' => $id,
            'aliases' => ['CVE-2024-1111'],
            'summary' => 'openssl security update',
            'details' => 'A vulnerability in openssl.',
            'severity' => [[
                'type' => 'CVSS_V3',
                'score' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H',
            ]],
            'affected' => [[
                'package' => ['ecosystem' => 'AlmaLinux:9', 'name' => 'openssl'],
                'ranges' => [[
                    'type' => 'ECOSYSTEM',
                    'events' => [
                        ['introduced' => '0'],
                        ['fixed' => '1:3.0.1-41.el9'],
                    ],
                ]],
            ]],
            'references' => [[
                'type' => 'ADVISORY',
                'url' => 'https://errata.almalinux.org/9/ALSA-2024-0001.html',
            ]],
            'modified' => '2026-01-01T00:00:00Z',
            'published' => '2026-01-01T00:00:00Z',
        ], $overrides);
    }

    public function test_scanner_uses_source_package_names_and_versions_for_ubuntu(): void
    {
        $inventory = $this->inventory([
            'os_id' => 'ubuntu',
            'os_version' => '22.04',
            'package_manager' => 'dpkg',
            'ecosystem' => 'Ubuntu:22.04',
        ], [[
            'name' => 'libssl3',
            'version' => '3.0.2-0ubuntu1.15',
            'source_name' => 'openssl',
            'source_version' => '3.0.2-0ubuntu1.15',
        ]]);

        Http::fake([
            'https://api.osv.dev/v1/querybatch' => function (Request $request) {
                $queries = $request->data()['queries'];
                $this->assertSame('Ubuntu:22.04', $queries[0]['package']['ecosystem']);
                $this->assertSame('openssl', $queries[0]['package']['name']);
                $this->assertSame('3.0.2-0ubuntu1.15', $queries[0]['version']);

                return Http::response(['results' => [[
                    'vulns' => [['id' => 'USN-2026-0001', 'modified' => '2026-01-01T00:00:00Z']],
                ]]], 200);
            },
            'https://api.osv.dev/v1/vulns/USN-2026-0001' => Http::response($this->advisory('USN-2026-0001', [
                'aliases' => ['CVE-2026-0001'],
                'affected' => [[
                    'package' => ['ecosystem' => 'Ubuntu:22.04:LTS', 'name' => 'openssl'],
                    'ranges' => [[
                        'type' => 'ECOSYSTEM',
                        'events' => [
                            ['introduced' => '0'],
                            ['fixed' => '3.0.2-0ubuntu1.16'],
                        ],
                    ]],
                ]],
            ]), 200),
        ]);

        $result = app(OsvScanner::class)->scan($inventory);

        $this->assertSame('full', $result['coverage']);
        $this->assertCount(1, $result['findings']);
        $finding = $result['findings'][0];
        $this->assertSame('openssl', $finding['package_name']);
        $this->assertSame('3.0.2-0ubuntu1.15', $finding['installed_version']);
        $this->assertSame('3.0.2-0ubuntu1.16', $finding['fixed_version']);
        $this->assertSame(['CVE-2026-0001'], $finding['cve_ids']);
    }

    public function test_scanner_paginates_and_skips_withdrawn_advisories(): void
    {
        $inventory = $this->inventory([], []);
        $this->assertSame(0, $inventory->package_count);
        ServerPackage::query()->create([
            'server_inventory_id' => $inventory->id,
            'name' => 'openssl',
            'version' => '1:3.0.1-40.el9',
            'arch' => 'x86_64',
        ]);

        $calls = 0;
        Http::fake([
            'https://api.osv.dev/v1/querybatch' => function (Request $request) use (&$calls) {
                $calls++;
                $query = $request->data()['queries'][0];

                if (($query['page_token'] ?? null) === 'page-2') {
                    return Http::response(['results' => [[
                        'vulns' => [['id' => 'ALSA-2026:0002']],
                    ]]], 200);
                }

                return Http::response(['results' => [[
                    'vulns' => [['id' => 'ALSA-2026:0001']],
                    'next_page_token' => 'page-2',
                ]]], 200);
            },
            'https://api.osv.dev/v1/vulns/ALSA-2026:0001' => Http::response($this->advisory('ALSA-2026:0001', [
                'withdrawn' => '2026-01-02T00:00:00Z',
            ]), 200),
            'https://api.osv.dev/v1/vulns/ALSA-2026:0002' => Http::response($this->advisory('ALSA-2026:0002', [
                'aliases' => ['CVE-2026-0002'],
            ]), 200),
        ]);

        $result = app(OsvScanner::class)->scan($inventory);

        $this->assertSame(2, $calls);
        $this->assertCount(1, $result['findings']);
        $this->assertSame('ALSA-2026:0002', $result['findings'][0]['advisory_id']);
        $this->assertSame(['CVE-2026-0002'], $result['findings'][0]['cve_ids']);
    }

    public function test_scanner_splits_queries_into_batches(): void
    {
        config(['vulnerabilities.osv.batch_size' => 2]);
        $inventory = $this->inventory([], [
            ['name' => 'openssl', 'version' => '1:3.0.1-40.el9'],
            ['name' => 'curl', 'version' => '7.76.1-29.el9'],
            ['name' => 'bash', 'version' => '5.1.8-9.el9'],
        ]);

        $batchSizes = [];
        Http::fake([
            'https://api.osv.dev/v1/querybatch' => function (Request $request) use (&$batchSizes) {
                $queries = $request->data()['queries'];
                $batchSizes[] = count($queries);

                return Http::response([
                    'results' => array_fill(0, count($queries), []),
                ], 200);
            },
        ]);

        $result = app(OsvScanner::class)->scan($inventory);

        $this->assertSame([2, 1], $batchSizes);
        $this->assertSame([], $result['findings']);
        $this->assertSame('full', $result['coverage']);
    }

    public function test_scanner_reuses_fresh_query_cache(): void
    {
        $inventory = $this->inventory([], []);
        ServerPackage::query()->create([
            'server_inventory_id' => $inventory->id,
            'name' => 'openssl',
            'version' => '1:3.0.1-40.el9',
            'arch' => 'x86_64',
        ]);
        OsvQueryCache::query()->create([
            'ecosystem' => 'AlmaLinux:9',
            'package_name' => 'openssl',
            'version' => '1:3.0.1-40.el9',
            'vuln_ids' => ['ALSA-2026:0001'],
            'expires_at' => now()->addHour(),
        ]);

        Http::fake([
            'https://api.osv.dev/v1/vulns/ALSA-2026:0001' => Http::response($this->advisory('ALSA-2026:0001'), 200),
        ]);

        $result = app(OsvScanner::class)->scan($inventory);

        $this->assertCount(1, $result['findings']);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/v1/querybatch'));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/v1/vulns/ALSA-2026:0001'));
    }

    public function test_runner_replaces_findings_atomically_and_marks_inventory_completed(): void
    {
        $inventory = $this->inventory([], [
            ['name' => 'openssl', 'version' => '1:3.0.1-40.el9'],
        ]);
        $oldFinding = VulnerabilityFinding::query()->create([
            'server_id' => $inventory->server_id,
            'server_inventory_id' => $inventory->id,
            'advisory_id' => 'OLD-ADVISORY',
            'package_name' => 'old-package',
            'installed_version' => '1.0',
            'cve_ids' => [],
        ]);

        Http::fake([
            'https://api.osv.dev/v1/querybatch' => Http::response(['results' => [[
                'vulns' => [['id' => 'ALSA-2026:0001']],
            ]]], 200),
            'https://api.osv.dev/v1/vulns/ALSA-2026:0001' => Http::response($this->advisory('ALSA-2026:0001'), 200),
        ]);

        $runner = app(ScanRunner::class);
        $runner->run($inventory);

        $inventory->refresh();
        $this->assertSame('completed', $inventory->scan_status);
        $this->assertNotNull($inventory->scanned_at);
        $this->assertNull($inventory->scan_error);
        $this->assertSame('full', $inventory->coverage);
        $this->assertDatabaseMissing('vulnerability_findings', ['id' => $oldFinding->id]);
        $this->assertDatabaseHas('vulnerability_findings', [
            'server_id' => $inventory->server_id,
            'server_inventory_id' => $inventory->id,
            'advisory_id' => 'ALSA-2026:0001',
            'package_name' => 'openssl',
            'fixed_version' => '1:3.0.1-41.el9',
        ]);
    }

    public function test_runner_preserves_previous_findings_and_marks_inventory_failed_on_error(): void
    {
        $previous = $this->inventory([
            'hash' => str_repeat('b', 64),
            'scan_status' => 'completed',
            'scanned_at' => now()->subHour(),
        ], [
            ['name' => 'openssl', 'version' => '1:3.0.1-40.el9'],
        ]);
        $previousFinding = VulnerabilityFinding::query()->create([
            'server_id' => $previous->server_id,
            'server_inventory_id' => $previous->id,
            'advisory_id' => 'ALSA-2026:0001',
            'package_name' => 'openssl',
            'installed_version' => '1:3.0.1-40.el9',
            'cve_ids' => ['CVE-2024-1111'],
        ]);

        $current = ServerInventory::query()->create([
            'server_id' => $previous->server_id,
            'hash' => str_repeat('c', 64),
            'os_id' => 'almalinux',
            'os_version' => '9',
            'arch' => 'x86_64',
            'package_manager' => 'rpm',
            'ecosystem' => 'AlmaLinux:9',
            'coverage' => 'full',
            'package_count' => 1,
            'collected_at' => now(),
            'received_at' => now(),
            'scan_status' => 'pending',
        ]);
        ServerPackage::query()->create([
            'server_inventory_id' => $current->id,
            'name' => 'openssl',
            'version' => '1:3.0.1-40.el9',
            'arch' => 'x86_64',
        ]);

        Http::fake([
            'https://api.osv.dev/v1/querybatch' => Http::response(['error' => 'unavailable'], 500),
        ]);

        app(ScanRunner::class)->run($current);

        $current->refresh();
        $previous->refresh();
        $this->assertSame('failed', $current->scan_status);
        $this->assertNotNull($current->scan_error);
        $this->assertSame('completed', $previous->scan_status);
        $this->assertDatabaseHas('vulnerability_findings', ['id' => $previousFinding->id]);
    }

    public function test_scanner_rejects_short_querybatch_results_without_caching(): void
    {
        $inventory = $this->inventory([], [
            ['name' => 'openssl', 'version' => '1:3.0.1-40.el9'],
        ]);

        Http::fake([
            'https://api.osv.dev/v1/querybatch' => Http::response(['results' => []], 200),
        ]);

        try {
            app(OsvScanner::class)->scan($inventory);
            $this->fail('A short querybatch result should throw.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('result count', $exception->getMessage());
        }

        $this->assertDatabaseCount('osv_query_cache', 0);
    }

    public function test_scanner_aborts_when_pagination_never_ends_and_does_not_cache_truncated_results(): void
    {
        $inventory = $this->inventory([], [
            ['name' => 'openssl', 'version' => '1:3.0.1-40.el9'],
        ]);

        Http::fake([
            'https://api.osv.dev/v1/querybatch' => Http::response(['results' => [[
                'vulns' => [['id' => 'ALSA-2026:0001']],
                'next_page_token' => 'next',
            ]]], 200),
        ]);

        try {
            app(OsvScanner::class)->scan($inventory);
            $this->fail('Endless pagination should throw.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('pagination limit', $exception->getMessage());
        }

        $this->assertDatabaseCount('osv_query_cache', 0);
    }

    public function test_advisory_fixed_version_ignores_non_ecosystem_ranges(): void
    {
        $inventory = $this->inventory([], [
            ['name' => 'openssl', 'version' => '1:3.0.1-40.el9'],
        ]);

        Http::fake([
            'https://api.osv.dev/v1/querybatch' => Http::response(['results' => [[
                'vulns' => [['id' => 'ALSA-2026:0001']],
            ]]], 200),
            'https://api.osv.dev/v1/vulns/ALSA-2026:0001' => Http::response($this->advisory('ALSA-2026:0001', [
                'affected' => [[
                    'package' => ['ecosystem' => 'AlmaLinux:9', 'name' => 'openssl'],
                    'ranges' => [
                        [
                            'type' => 'GIT',
                            'events' => [
                                ['introduced' => '0'],
                                ['fixed' => '1:3.0.1-41.el9'],
                            ],
                        ],
                        [
                            'type' => 'ECOSYSTEM',
                            'events' => [
                                ['introduced' => '0'],
                                ['fixed' => '1:3.0.1-42.el9'],
                            ],
                        ],
                    ],
                ]],
            ]), 200),
        ]);

        $result = app(OsvScanner::class)->scan($inventory);

        $this->assertCount(1, $result['findings']);
        $this->assertSame('1:3.0.1-42.el9', $result['findings'][0]['fixed_version']);
    }

    public function test_runner_preserves_completed_inventory_and_findings_when_rescan_fails(): void
    {
        $inventory = $this->inventory([
            'scan_status' => 'completed',
            'scanned_at' => now()->subHour(),
        ], [
            ['name' => 'openssl', 'version' => '1:3.0.1-40.el9'],
        ]);
        $finding = VulnerabilityFinding::query()->create([
            'server_id' => $inventory->server_id,
            'server_inventory_id' => $inventory->id,
            'advisory_id' => 'ALSA-2026:0001',
            'package_name' => 'openssl',
            'installed_version' => '1:3.0.1-40.el9',
            'cve_ids' => ['CVE-2024-1111'],
        ]);
        $scannedAt = $inventory->scanned_at;

        Http::fake([
            'https://api.osv.dev/v1/querybatch' => Http::response(['error' => 'unavailable'], 500),
        ]);

        app(ScanRunner::class)->run($inventory);

        $inventory->refresh();
        $this->assertSame('completed', $inventory->scan_status);
        $this->assertTrue($inventory->scanned_at->equalTo($scannedAt));
        $this->assertDatabaseHas('vulnerability_findings', ['id' => $finding->id]);
        $this->assertSame(1, VulnerabilityFinding::query()->count());
    }

    public function test_runner_does_not_fail_scan_when_enrichment_throws(): void
    {
        $inventory = $this->inventory([], []);
        $this->mock(FindingEnricher::class, function ($mock): void {
            $mock->shouldReceive('refreshAll')->once()->andThrow(new RuntimeException('enrichment failed'));
        });

        Http::fake([
            'https://api.osv.dev/v1/querybatch' => Http::response(['results' => []], 200),
        ]);

        app(ScanRunner::class)->run($inventory);

        $inventory->refresh();
        $this->assertSame('completed', $inventory->scan_status);
        $this->assertNull($inventory->scan_error);
    }

    public function test_scan_job_has_a_timeout_that_fits_inside_the_queue_retry_window(): void
    {
        $job = new ScanServerInventory('inventory-id');

        $this->assertGreaterThanOrEqual(180, $job->timeout);
        $this->assertGreaterThanOrEqual(3, $job->tries);
        $this->assertGreaterThan($job->timeout, (int) config('queue.connections.database.retry_after'));
    }

    public function test_scan_job_invokes_runner_with_serialized_inventory_id(): void
    {
        $inventory = $this->inventory();
        Http::fake([
            'https://api.osv.dev/v1/querybatch' => Http::response(['results' => []], 200),
        ]);

        (new ScanServerInventory($inventory->id))->handle(app(ScanRunner::class));

        $this->assertSame('completed', $inventory->fresh()->scan_status);
    }
}
