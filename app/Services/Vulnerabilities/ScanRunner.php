<?php

namespace App\Services\Vulnerabilities;

use App\Models\OvalFeed;
use App\Models\ServerInventory;
use App\Models\VulnerabilityFinding;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ScanRunner
{
    public function __construct(
        private OsvScanner $scanner,
        private FindingEnricher $enricher,
        private OvalEvaluator $ovalEvaluator,
    ) {
    }

    public function run(ServerInventory $inventory): void
    {
        $wasCompleted = $inventory->scan_status === 'completed';

        try {
            $result = $this->scanner->scan($inventory);
            $findings = $result['findings'];
            $coverage = $result['coverage'];
            $reason = $result['reason'] ?? null;

            if (strtolower((string) $inventory->os_id) === 'cloudlinux') {
                $major = (int) strtok((string) $inventory->os_version, '.');
                $feed = OvalFeed::query()
                    ->where('family', 'cloudlinux')
                    ->where('major', $major)
                    ->where('active', true)
                    ->first();

                if ($feed !== null) {
                    $oval = $this->ovalEvaluator->evaluate($inventory, $feed);
                    $findings = array_merge($findings, $oval['findings']);
                    $coverage = $oval['coverage'];
                    $reason = $oval['reason'];
                } else {
                    $coverage = 'limited';
                    $reason = "CloudLinux OVAL feed not available for major {$major}";
                }
            }

            DB::transaction(function () use ($inventory, $findings, $coverage, $reason): void {
                VulnerabilityFinding::query()
                    ->where('server_inventory_id', $inventory->id)
                    ->delete();

                foreach ($findings as $finding) {
                    VulnerabilityFinding::query()->create([
                        'server_id' => $inventory->server_id,
                        'server_inventory_id' => $inventory->id,
                        'advisory_id' => $finding['advisory_id'],
                        'package_name' => $finding['package_name'],
                        'installed_version' => $finding['installed_version'],
                        'package_arch' => $finding['package_arch'] ?? null,
                        'fixed_version' => $finding['fixed_version'] ?? null,
                        'cve_ids' => $finding['cve_ids'] ?? [],
                        'severity_label' => $finding['severity_label'] ?? null,
                        'cvss_score' => $finding['cvss_score'] ?? null,
                        'is_kev' => false,
                        'epss_score' => null,
                        'epss_percentile' => null,
                    ]);
                }

                $inventory->forceFill([
                    'coverage' => $coverage,
                    'coverage_reason' => $reason,
                    'scan_status' => 'completed',
                    'scan_error' => null,
                    'scanned_at' => now(),
                ])->save();
            });

        } catch (Throwable $exception) {
            // A completed inventory may be rescanned by the daily job. A failed
            // rescan must not hide the findings from its last good scan.
            if (! $wasCompleted) {
                $inventory->forceFill([
                    'scan_status' => 'failed',
                    'scan_error' => Str::limit($exception->getMessage(), 2000),
                ])->save();
            }

            Log::warning('Vulnerability scan failed', [
                'inventory_id' => $inventory->id,
                'error' => Str::limit($exception->getMessage(), 500),
            ]);

            return;
        }

        try {
            $this->enricher->refreshAll();
        } catch (Throwable $exception) {
            // Enrichment happens after the findings commit. Its failure must
            // not turn a completed scan into a failed one.
            Log::warning('Vulnerability finding enrichment failed', [
                'inventory_id' => $inventory->id,
                'error' => Str::limit($exception->getMessage(), 500),
            ]);
        }
    }
}
