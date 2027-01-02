<?php

namespace App\Services\Vulnerabilities;

use App\Models\OsvQueryCache;
use App\Models\ServerInventory;
use App\Models\VulnerabilityAdvisory;
use App\Models\VulnerabilityAdvisoryCve;
use App\Support\Vulnerabilities\OsvAdvisoryParser;
use App\Support\Vulnerabilities\OsvEcosystemResolver;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OsvScanner
{
    public function __construct(private OsvAdvisoryParser $parser)
    {
    }

    /**
     * @return array{findings: list<array<string, mixed>>, coverage: string, reason: ?string}
     */
    public function scan(ServerInventory $inventory): array
    {
        $resolved = OsvEcosystemResolver::resolve([
            'os_id' => $inventory->os_id,
            'os_id_like' => $inventory->os_id_like,
            'os_version' => $inventory->os_version,
            'os_codename' => $inventory->os_codename,
            'arch' => $inventory->arch,
        ]);

        $ecosystem = $resolved['ecosystem'];
        $coverage = $resolved['coverage'];
        $reason = $resolved['reason'];

        if ($ecosystem === null) {
            return ['findings' => [], 'coverage' => $coverage, 'reason' => $reason];
        }

        $family = $inventory->package_manager === 'dpkg' ? 'deb' : 'rpm';
        $packages = $inventory->packages()->orderBy('id')->get();
        $queries = [];

        foreach ($packages as $package) {
            $name = $inventory->package_manager === 'dpkg' && filled($package->source_name)
                ? (string) $package->source_name
                : (string) $package->name;
            $version = $inventory->package_manager === 'dpkg' && filled($package->source_version)
                ? (string) $package->source_version
                : (string) $package->version;

            $key = $name."\0".$version;
            $queries[$key] ??= ['name' => $name, 'version' => $version, 'arch' => $package->arch];
        }

        $results = [];
        $pending = [];

        foreach ($queries as $key => $query) {
            $cache = OsvQueryCache::query()
                ->where('ecosystem', $ecosystem)
                ->where('package_name', $query['name'])
                ->where('version', $query['version'])
                ->first();

            if ($cache !== null
                && $cache->expires_at instanceof CarbonInterface
                && $cache->expires_at->isFuture()
                && is_array($cache->vuln_ids)) {
                $results[$key] = array_values(array_filter($cache->vuln_ids, 'is_string'));
                continue;
            }

            $pending[$key] = $query;
        }

        $batchSize = max(1, (int) config('vulnerabilities.osv.batch_size', 1000));
        $ttlHours = max(1, (int) config('vulnerabilities.osv.cache_ttl_hours', 24));

        foreach (array_chunk($pending, $batchSize, true) as $chunk) {
            $keys = array_keys($chunk);
            $queriesPayload = [];

            foreach (array_values($chunk) as $query) {
                $queriesPayload[] = [
                    'package' => ['name' => $query['name'], 'ecosystem' => $ecosystem],
                    'version' => $query['version'],
                ];
            }

            $data = $this->postJson('/v1/querybatch', ['queries' => $queriesPayload]);
            $batchResults = $data['results'] ?? null;

            if (! is_array($batchResults) || count($batchResults) !== count($queriesPayload)) {
                throw new RuntimeException('OSV querybatch response result count does not match the queries.');
            }

            foreach (array_values($chunk) as $index => $query) {
                $key = $keys[$index];
                if (! is_array($batchResults[$index] ?? null)) {
                    throw new RuntimeException('OSV querybatch response is missing a result entry.');
                }
                $result = $batchResults[$index];
                $ids = $this->vulnIds($result['vulns'] ?? []);
                $token = $result['next_page_token'] ?? null;

                $guard = 0;
                while (is_string($token) && $token !== '') {
                    if ($guard >= 50) {
                        throw new RuntimeException('OSV pagination limit exceeded while collecting vulnerabilities.');
                    }
                    $guard++;
                    $pageData = $this->postJson('/v1/querybatch', [
                        'queries' => [[
                            'package' => ['name' => $query['name'], 'ecosystem' => $ecosystem],
                            'version' => $query['version'],
                            'page_token' => $token,
                        ]],
                    ]);
                    $pageResults = $pageData['results'] ?? null;
                    if (! is_array($pageResults) || ! is_array($pageResults[0] ?? null)) {
                        throw new RuntimeException('OSV querybatch pagination response is invalid.');
                    }
                    $pageResult = $pageResults[0];
                    $ids = array_values(array_unique(array_merge($ids, $this->vulnIds($pageResult['vulns'] ?? []))));
                    $token = $pageResult['next_page_token'] ?? null;
                }

                $results[$key] = $ids;
                OsvQueryCache::query()->updateOrCreate(
                    [
                        'ecosystem' => $ecosystem,
                        'package_name' => $query['name'],
                        'version' => $query['version'],
                    ],
                    [
                        'vuln_ids' => $ids,
                        'result' => ['vuln_ids' => $ids],
                        'expires_at' => now()->addHours($ttlHours),
                    ],
                );
            }
        }

        $vulnIds = [];
        foreach ($results as $ids) {
            foreach ($ids as $id) {
                $vulnIds[$id] = true;
            }
        }

        $rawAdvisories = [];
        foreach (array_keys($vulnIds) as $id) {
            $rawAdvisories[$id] = $this->loadAdvisory($id);
        }

        $findings = [];
        $seen = [];

        foreach ($queries as $key => $query) {
            foreach ($results[$key] ?? [] as $id) {
                $raw = $rawAdvisories[$id] ?? null;
                if (! is_array($raw) || filled($raw['withdrawn'] ?? null)) {
                    continue;
                }

                $parsed = $this->parser->parse($raw);
                $fixed = $this->parser->fixedVersion(
                    $raw,
                    $ecosystem,
                    $query['name'],
                    $query['version'],
                    $family,
                );
                $dedupe = $id."\0".$query['name']."\0".$query['version'];
                if (isset($seen[$dedupe])) {
                    continue;
                }
                $seen[$dedupe] = true;

                $findings[] = [
                    'advisory_id' => $parsed['advisory_id'],
                    'package_name' => $query['name'],
                    'installed_version' => $query['version'],
                    'package_arch' => $query['arch'],
                    'fixed_version' => $fixed,
                    'cve_ids' => $parsed['cve_ids'],
                    'severity_label' => $parsed['severity'],
                    'cvss_score' => $parsed['cvss_score'],
                ];
            }
        }

        return ['findings' => $findings, 'coverage' => $coverage, 'reason' => $reason];
    }

    /**
     * @return array<string, mixed>
     */
    private function loadAdvisory(string $id): array
    {
        $existing = VulnerabilityAdvisory::query()->find($id);
        $ttlHours = max(1, (int) config('vulnerabilities.osv.detail_cache_hours', 24));

        if ($existing !== null
            && $existing->fetched_at instanceof CarbonInterface
            && $existing->fetched_at->gt(now()->subHours($ttlHours))
            && is_array($existing->raw)) {
            return $existing->raw;
        }

        $response = Http::acceptJson()
            ->timeout(max(1, (int) config('vulnerabilities.osv.timeout', 20)))
            ->get($this->baseUrl().'/v1/vulns/'.$id);

        if ($response->failed()) {
            throw new RuntimeException('OSV advisory fetch failed for '.$id.': HTTP '.$response->status());
        }

        $raw = $response->json();
        if (! is_array($raw)) {
            throw new RuntimeException('OSV advisory response was invalid for '.$id);
        }

        $parsed = $this->parser->parse($raw);
        $modifiedAt = null;
        if (is_string($raw['modified'] ?? null) && $raw['modified'] !== '') {
            try {
                $modifiedAt = Carbon::parse($raw['modified']);
            } catch (\Throwable) {
                $modifiedAt = null;
            }
        }

        VulnerabilityAdvisory::query()->updateOrCreate(
            ['advisory_id' => $id],
            [
                'title' => $parsed['title'],
                'description' => $parsed['description'],
                'severity' => $parsed['severity'],
                'cvss_score' => $parsed['cvss_score'],
                'cve_ids' => $parsed['cve_ids'],
                'references' => $parsed['references'],
                'raw' => $raw,
                'modified_at' => $modifiedAt,
                'fetched_at' => now(),
            ],
        );

        VulnerabilityAdvisoryCve::query()->where('advisory_id', $id)->delete();
        foreach ($parsed['cve_ids'] as $cve) {
            VulnerabilityAdvisoryCve::query()->create([
                'advisory_id' => $id,
                'cve_id' => $cve,
            ]);
        }

        return $raw;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function postJson(string $path, array $payload): array
    {
        $response = Http::acceptJson()
            ->asJson()
            ->timeout(max(1, (int) config('vulnerabilities.osv.timeout', 20)))
            ->post($this->baseUrl().$path, $payload);

        if ($response->failed()) {
            throw new RuntimeException('OSV query failed: HTTP '.$response->status());
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new RuntimeException('OSV query response was invalid.');
        }

        return $data;
    }

    /**
     * @return list<string>
     */
    private function vulnIds(mixed $vulns): array
    {
        if (! is_array($vulns)) {
            return [];
        }

        $ids = [];
        foreach ($vulns as $vuln) {
            if (is_array($vuln) && is_string($vuln['id'] ?? null) && $vuln['id'] !== '') {
                $ids[] = $vuln['id'];
            }
        }

        return array_values(array_unique($ids));
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('vulnerabilities.osv.base_url', 'https://api.osv.dev'), '/');
    }
}
