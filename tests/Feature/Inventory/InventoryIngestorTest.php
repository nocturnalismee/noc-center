<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Jobs\ScanServerInventory;
use App\Models\Server;
use App\Models\ServerInventory;
use App\Models\ServerPackage;
use App\Services\Tokens\TokenService;
use App\Services\Vulnerabilities\InventoryIngestor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class InventoryIngestorTest extends TestCase
{
    use RefreshDatabase;

    private function server(): Server
    {
        return Server::query()->create([
            'name' => 'web-01',
            'hostname' => 'web-01.example.test',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>|null  $packages
     * @return array<string, mixed>
     */
    private function payload(?array $packages = null, string $collectedAt = '2027-01-02T04:00:00Z'): array
    {
        return [
            'schema' => 1,
            'collected_at' => $collectedAt,
            'system' => [
                'os_id' => 'ubuntu',
                'os_id_like' => 'debian',
                'os_version' => '22.04',
                'os_codename' => 'jammy',
                'os_pretty_name' => 'Ubuntu 22.04.4 LTS',
                'arch' => 'x86_64',
                'package_manager' => 'dpkg',
            ],
            'packages' => $packages ?? [
                [
                    'name' => 'openssl',
                    'version' => '3.0.2-0ubuntu1.16',
                    'arch' => 'amd64',
                    'source_name' => 'openssl',
                    'source_version' => '3.0.2-0ubuntu1.15',
                ],
            ],
        ];
    }

    public function test_ingest_stores_inventory_and_packages_and_queues_scan(): void
    {
        Queue::fake();
        $server = $this->server();
        $ingestor = app(InventoryIngestor::class);

        $result = $ingestor->ingest($server, $this->payload());

        $this->assertFalse($result['unchanged']);
        $this->assertInstanceOf(ServerInventory::class, $result['inventory']);
        $this->assertSame('Ubuntu:22.04', $result['inventory']->ecosystem);
        $this->assertSame('full', $result['inventory']->coverage);
        $this->assertSame('pending', $result['inventory']->scan_status);
        $this->assertSame(1, $result['inventory']->package_count);
        $this->assertDatabaseHas('server_inventories', [
            'id' => $result['inventory']->id,
            'server_id' => $server->id,
            'hash' => $result['inventory']->hash,
            'os_id' => 'ubuntu',
            'package_count' => 1,
        ]);
        $this->assertDatabaseHas('server_packages', [
            'server_inventory_id' => $result['inventory']->id,
            'name' => 'openssl',
            'version' => '3.0.2-0ubuntu1.16',
            'arch' => 'amd64',
            'source_name' => 'openssl',
            'source_version' => '3.0.2-0ubuntu1.15',
        ]);
        $this->assertSame(1, ServerPackage::query()->count());
        Queue::assertPushed(ScanServerInventory::class, 1);
    }

    public function test_canonical_hash_ignores_package_order_and_collection_time(): void
    {
        Queue::fake();
        $server = $this->server();
        $ingestor = app(InventoryIngestor::class);
        $packages = [
            ['name' => 'bash', 'version' => '5.1-6ubuntu1', 'arch' => 'amd64', 'source_name' => 'bash', 'source_version' => '5.1-6ubuntu1'],
            ['name' => 'openssl', 'version' => '3.0.2-0ubuntu1.16', 'arch' => 'amd64', 'source_name' => 'openssl', 'source_version' => '3.0.2-0ubuntu1.15'],
        ];

        $first = $ingestor->ingest($server, $this->payload($packages, '2027-01-02T04:00:00Z'));
        $second = $ingestor->ingest($server, $this->payload(array_reverse($packages), '2027-01-02T05:00:00Z'));

        $this->assertFalse($first['unchanged']);
        $this->assertTrue($second['unchanged']);
        $this->assertSame($first['inventory']->id, $second['inventory']->id);
        $this->assertSame($first['inventory']->hash, $second['inventory']->hash);
        $this->assertSame(1, ServerInventory::query()->count());
        Queue::assertPushed(ScanServerInventory::class, 1);
    }

    public function test_changed_inventory_creates_new_record_and_queues_scan(): void
    {
        Queue::fake();
        $server = $this->server();
        $ingestor = app(InventoryIngestor::class);
        $first = $ingestor->ingest($server, $this->payload());
        $changed = $this->payload([
            [
                'name' => 'openssl',
                'version' => '3.0.2-0ubuntu1.17',
                'arch' => 'amd64',
                'source_name' => 'openssl',
                'source_version' => '3.0.2-0ubuntu1.17',
            ],
        ]);

        $second = $ingestor->ingest($server, $changed);

        $this->assertFalse($second['unchanged']);
        $this->assertNotSame($first['inventory']->id, $second['inventory']->id);
        $this->assertSame(2, ServerInventory::query()->count());
        $this->assertSame(1, ServerPackage::query()->where('server_inventory_id', $second['inventory']->id)->count());
        Queue::assertPushed(ScanServerInventory::class, 2);
    }

    public function test_failed_inventory_with_same_hash_is_retried(): void
    {
        Queue::fake();
        $server = $this->server();
        $ingestor = app(InventoryIngestor::class);
        $first = $ingestor->ingest($server, $this->payload());
        $first['inventory']->update([
            'scan_status' => 'failed',
            'scan_error' => 'OSV unavailable',
        ]);

        $second = $ingestor->ingest($server, $this->payload());

        $this->assertFalse($second['unchanged']);
        $this->assertSame($first['inventory']->id, $second['inventory']->id);
        $this->assertSame(1, ServerInventory::query()->count());
        $this->assertSame('pending', $second['inventory']->fresh()->scan_status);
        $this->assertNull($second['inventory']->fresh()->scan_error);
        Queue::assertPushed(ScanServerInventory::class, 2);
    }

    public function test_rhel_inventory_is_marked_limited(): void
    {
        Queue::fake();
        $server = $this->server();
        $payload = $this->payload();
        $payload['system'] = [
            'os_id' => 'rhel',
            'os_id_like' => 'fedora',
            'os_version' => '9.4',
            'os_codename' => '',
            'os_pretty_name' => 'Red Hat Enterprise Linux 9.4',
            'arch' => 'x86_64',
            'package_manager' => 'rpm',
        ];

        $result = app(InventoryIngestor::class)->ingest($server, $payload);

        $this->assertSame('limited', $result['inventory']->coverage);
        $this->assertNotNull($result['inventory']->coverage_reason);
    }

    public function test_token_resolution_helper_plaintext_is_available(): void
    {
        $token = app(TokenService::class)->issue($this->server());

        $this->assertStringStartsWith('noc_', $token->plain);
    }
}
