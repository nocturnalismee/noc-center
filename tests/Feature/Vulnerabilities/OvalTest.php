<?php

namespace Tests\Feature\Vulnerabilities;

use App\Jobs\SyncCloudLinuxOval;
use App\Models\OvalFeed;
use App\Models\Server;
use App\Models\ServerInventory;
use App\Models\ServerPackage;
use App\Models\VulnerabilitySyncState;
use App\Services\Vulnerabilities\FeedHttp;
use App\Services\Vulnerabilities\OvalEvaluator;
use App\Services\Vulnerabilities\OvalSynchronizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OvalTest extends TestCase
{
    use RefreshDatabase;

    private function fixturePath(): string
    {
        return base_path('tests/Fixtures/oval/cloudlinux-9.xml');
    }

    private function cloudlinuxInventory(array $packages, string $osVersion = '9'): ServerInventory
    {
        $server = Server::query()->create(['name' => 'cl-01', 'hostname' => 'cl-01.example.test']);
        $inventory = ServerInventory::query()->create([
            'server_id' => $server->id,
            'hash' => str_repeat('d', 64),
            'os_id' => 'cloudlinux',
            'os_version' => $osVersion,
            'arch' => 'x86_64',
            'package_manager' => 'rpm',
            'ecosystem' => null,
            'coverage' => 'pending',
            'package_count' => count($packages),
            'collected_at' => now(),
            'received_at' => now(),
            'scan_status' => 'pending',
        ]);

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

    public function test_import_stores_feed_definitions_and_skips_unsupported(): void
    {
        $feed = app(OvalSynchronizer::class)->import(9, $this->fixturePath());

        $this->assertSame('cloudlinux', $feed->family);
        $this->assertSame(9, $feed->major);
        $this->assertSame('5.10', $feed->schema_version);
        $this->assertSame(3, $feed->definition_count);
        $this->assertSame(1, $feed->skipped_count);
        $this->assertTrue($feed->active);
        $this->assertCount(3, $feed->definitions()->get());
        $this->assertSame(1, OvalFeed::query()->count());
        $this->assertSame(1, OvalFeed::query()->first()->definitions()->where('skipped', true)->count());
    }

    public function test_import_failure_preserves_existing_feed(): void
    {
        $feed = app(OvalSynchronizer::class)->import(9, $this->fixturePath());
        $bad = tempnam(sys_get_temp_dir(), 'oval');
        file_put_contents($bad, '<oval_definitions><definitions>');

        try {
            try {
                app(OvalSynchronizer::class)->import(9, $bad);
                $this->fail('Expected invalid OVAL to throw.');
            } catch (\RuntimeException) {
                // expected
            }
        } finally {
            @unlink($bad);
        }

        $this->assertSame(1, OvalFeed::query()->where('family', 'cloudlinux')->where('major', 9)->count());
        $this->assertSame(3, $feed->fresh()->definitions()->count());
        $this->assertSame(3, $feed->fresh()->definition_count);
    }

    public function test_evaluator_matches_vulnerable_packages_and_ignores_fixed_or_other_arch(): void
    {
        $feed = app(OvalSynchronizer::class)->import(9, $this->fixturePath());
        $inventory = $this->cloudlinuxInventory([
            ['name' => 'openssl', 'version' => '1:3.0.1-40.el9', 'arch' => 'x86_64'],
            ['name' => 'openssl', 'version' => '1:3.0.1-41.el9', 'arch' => 'x86_64'],
            ['name' => 'openssl', 'version' => '1:3.0.1-39.el9', 'arch' => 'ppc64le'],
        ]);

        $result = app(OvalEvaluator::class)->evaluate($inventory, $feed);

        $this->assertSame('limited', $result['coverage']);
        $this->assertStringContainsString('skipped', (string) $result['reason']);
        $this->assertCount(1, $result['findings']);
        $finding = $result['findings'][0];
        $this->assertSame('CLSA-2026:118078', $finding['advisory_id']);
        $this->assertSame('openssl', $finding['package_name']);
        $this->assertSame('1:3.0.1-40.el9', $finding['installed_version']);
        $this->assertSame('1:3.0.1-41.el9', $finding['fixed_version']);
        $this->assertSame(['CVE-2026-1180'], $finding['cve_ids']);
    }

    public function test_evaluator_returns_full_when_no_definitions_skipped(): void
    {
        $feed = OvalFeed::query()->create([
            'family' => 'cloudlinux', 'major' => 8, 'schema_version' => '5.10',
            'definition_count' => 0, 'skipped_count' => 0, 'skipped_reasons' => [],
            'synced_at' => now(), 'active' => true,
        ]);
        $inventory = $this->cloudlinuxInventory([], '8');

        $result = app(OvalEvaluator::class)->evaluate($inventory, $feed);

        $this->assertSame('full', $result['coverage']);
        $this->assertNull($result['reason']);
        $this->assertSame([], $result['findings']);
    }

    public function test_evaluator_handles_negated_criteria_rpmverifyfile_and_version_components(): void
    {
        $feed = app(OvalSynchronizer::class)->import(9, base_path('tests/Fixtures/oval/supported-edge-cases.xml'));
        $this->assertSame(3, $feed->definition_count);
        $this->assertSame(0, $feed->skipped_count);

        $inventory = $this->cloudlinuxInventory([
            ['name' => 'openssl', 'version' => '1:3.0.1-40.el9', 'arch' => 'x86_64'],
            ['name' => 'curl', 'version' => '8.0.0-1.el9', 'arch' => 'x86_64'],
            ['name' => 'cloudlinux-release', 'version' => '9.4-1.el9', 'arch' => 'x86_64'],
        ]);

        $result = app(OvalEvaluator::class)->evaluate($inventory, $feed);

        $this->assertSame('full', $result['coverage']);
        $this->assertNull($result['reason']);
        $ids = array_column($result['findings'], 'advisory_id');
        sort($ids);
        $this->assertSame(['CLSA-2026:130001', 'CLSA-2026:130002', 'CLSA-2026:130003'], $ids);
    }

    public function test_evaluator_release_check_matches_feed_major(): void
    {
        $feed = app(OvalSynchronizer::class)->import(9, $this->fixturePath());
        $inventory = $this->cloudlinuxInventory([
            ['name' => 'cloudlinux-release', 'version' => '9.4-1.el9', 'arch' => 'x86_64'],
            ['name' => 'openssl', 'version' => '1:3.0.1-40.el9', 'arch' => 'x86_64'],
        ]);

        $result = app(OvalEvaluator::class)->evaluate($inventory, $feed);

        $this->assertCount(1, array_filter($result['findings'], fn ($f) => $f['advisory_id'] === 'CLSA-2026:120001'));
    }

    public function test_feed_http_can_stream_a_response_to_a_file(): void
    {
        Http::fake([
            'https://errata.example.test/oval.xml' => Http::response('<oval_definitions/>'),
        ]);
        $path = tempnam(sys_get_temp_dir(), 'oval-feed-');

        try {
            app(FeedHttp::class)->download('https://errata.example.test/oval.xml', $path, 240);
            $this->assertSame('<oval_definitions/>', file_get_contents($path));
        } finally {
            @unlink($path);
        }
    }

    public function test_sync_job_allows_large_feed_download_and_records_success(): void
    {
        $xml = file_get_contents($this->fixturePath());
        Http::fake([
            'https://errata.cloudlinux.com/oval/org.cloudlinux.clsa-9.xml' => Http::response($xml),
        ]);

        $job = new SyncCloudLinuxOval(9);
        $this->assertGreaterThanOrEqual(240, $job->timeout);
        $this->assertGreaterThan($job->timeout, (int) config('queue.connections.database.retry_after'));

        $job->handle(app(FeedHttp::class), app(OvalSynchronizer::class));

        $this->assertSame(3, OvalFeed::query()->where('major', 9)->firstOrFail()->definition_count);
        $state = VulnerabilitySyncState::query()->where('source', 'oval:cloudlinux:9')->firstOrFail();
        $this->assertNotNull($state->last_success_at);
        $this->assertNull($state->last_error);
    }
}
