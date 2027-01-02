<?php

namespace App\Services\Vulnerabilities;

use App\Jobs\ScanServerInventory;
use App\Models\Server;
use App\Models\ServerInventory;
use App\Models\ServerPackage;
use App\Support\Vulnerabilities\OsvEcosystemResolver;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class InventoryIngestor
{
    /**
     * Store an inventory and queue a scan when it is new, changed, or a retry
     * of a previously failed scan.
     *
     * @param  array<string, mixed>  $payload
     * @return array{inventory: ServerInventory, unchanged: bool}
     */
    public function ingest(Server $server, array $payload): array
    {
        $system = $this->normaliseSystem($payload['system'] ?? []);
        $packages = $this->normalisePackages($payload['packages'] ?? []);
        $hash = $this->hash($system, $packages);
        $collectedAt = CarbonImmutable::parse((string) ($payload['collected_at'] ?? 'now'))->utc();
        $receivedAt = CarbonImmutable::now();
        $resolved = OsvEcosystemResolver::resolve($system);

        /** @var ServerInventory|null $latest */
        $latest = ServerInventory::query()
            ->where('server_id', $server->getKey())
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->first();

        if ($latest !== null && hash_equals($latest->hash, $hash)) {
            if ($latest->scan_status === 'failed') {
                $latest->update([
                    'received_at' => $receivedAt,
                    'scan_status' => 'pending',
                    'scan_error' => null,
                    'scanned_at' => null,
                ]);

                ScanServerInventory::dispatch($latest->id);

                return ['inventory' => $latest->fresh(), 'unchanged' => false];
            }

            $latest->update(['received_at' => $receivedAt]);

            return ['inventory' => $latest->fresh(), 'unchanged' => true];
        }

        $inventory = DB::transaction(function () use ($server, $hash, $system, $packages, $collectedAt, $receivedAt, $resolved) {
            $inventory = ServerInventory::query()->create([
                'server_id' => $server->getKey(),
                'hash' => $hash,
                'os_id' => $system['os_id'],
                'os_id_like' => $system['os_id_like'],
                'os_version' => $system['os_version'],
                'os_codename' => $system['os_codename'],
                'os_pretty_name' => $system['os_pretty_name'],
                'arch' => $system['arch'],
                'package_manager' => $system['package_manager'],
                'ecosystem' => $resolved['ecosystem'],
                'coverage' => $resolved['coverage'],
                'coverage_reason' => $resolved['reason'],
                'package_count' => count($packages),
                'collected_at' => $collectedAt,
                'received_at' => $receivedAt,
                'scan_status' => 'pending',
            ]);

            $now = $receivedAt;
            foreach (array_chunk($packages, 500) as $chunk) {
                $rows = [];
                foreach ($chunk as $package) {
                    $rows[] = [
                        'id' => (string) Str::ulid(),
                        'server_inventory_id' => $inventory->getKey(),
                        'name' => $package['name'],
                        'version' => $package['version'],
                        'arch' => $package['arch'],
                        'source_name' => $package['source_name'],
                        'source_version' => $package['source_version'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                ServerPackage::query()->insert($rows);
            }

            return $inventory;
        });

        ScanServerInventory::dispatch($inventory->id);

        return ['inventory' => $inventory, 'unchanged' => false];
    }

    /**
     * @param  array<string, mixed>  $system
     * @return array<string, string>
     */
    private function normaliseSystem(array $system): array
    {
        return [
            'os_id' => trim((string) ($system['os_id'] ?? '')),
            'os_id_like' => trim((string) ($system['os_id_like'] ?? '')),
            'os_version' => trim((string) ($system['os_version'] ?? '')),
            'os_codename' => trim((string) ($system['os_codename'] ?? '')),
            'os_pretty_name' => trim((string) ($system['os_pretty_name'] ?? '')),
            'arch' => trim((string) ($system['arch'] ?? '')),
            'package_manager' => strtolower(trim((string) ($system['package_manager'] ?? ''))),
        ];
    }

    /**
     * @param  iterable<array<string, mixed>>  $packages
     * @return list<array{name: string, version: string, arch: ?string, source_name: ?string, source_version: ?string}>
     */
    private function normalisePackages(iterable $packages): array
    {
        $normalised = [];
        foreach ($packages as $package) {
            $normalised[] = [
                'name' => trim((string) ($package['name'] ?? '')),
                'version' => trim((string) ($package['version'] ?? '')),
                'arch' => $this->nullableString($package['arch'] ?? null),
                'source_name' => $this->nullableString($package['source_name'] ?? null),
                'source_version' => $this->nullableString($package['source_version'] ?? null),
            ];
        }

        return $normalised;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    /**
     * @param  array<string, string>  $system
     * @param  list<array{name: string, version: string, arch: ?string, source_name: ?string, source_version: ?string}>  $packages
     */
    private function hash(array $system, array $packages): string
    {
        usort($packages, static function (array $a, array $b): int {
            return [$a['name'], $a['version'], $a['arch'] ?? '', $a['source_name'] ?? '', $a['source_version'] ?? '']
                <=> [$b['name'], $b['version'], $b['arch'] ?? '', $b['source_name'] ?? '', $b['source_version'] ?? ''];
        });

        $canonical = json_encode(
            ['system' => $system, 'packages' => $packages],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
        );

        return hash('sha256', $canonical);
    }
}
