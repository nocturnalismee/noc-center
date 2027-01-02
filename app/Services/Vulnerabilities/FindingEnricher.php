<?php

namespace App\Services\Vulnerabilities;

use App\Models\EpssScore;
use App\Models\KevEntry;
use App\Models\VulnerabilityFinding;

class FindingEnricher
{
    public function refreshAll(): void
    {
        VulnerabilityFinding::query()
            ->orderBy('id')
            ->chunk(200, function ($findings): void {
                foreach ($findings as $finding) {
                    $cves = collect($finding->cve_ids ?? [])
                        ->filter(static fn (mixed $cve): bool => is_string($cve) && $cve !== '')
                        ->map(static fn (string $cve): string => strtoupper($cve))
                        ->unique()
                        ->values();

                    if ($cves->isEmpty()) {
                        $finding->forceFill([
                            'is_kev' => false,
                            'epss_score' => null,
                            'epss_percentile' => null,
                        ])->save();

                        continue;
                    }

                    $isKev = KevEntry::query()->whereIn('cve_id', $cves)->exists();
                    $bestScore = null;
                    $bestPercentile = null;

                    foreach (EpssScore::query()->whereIn('cve_id', $cves)->get() as $score) {
                        if ($bestScore === null
                            || $score->score > $bestScore
                            || ($score->score === $bestScore && ($score->percentile ?? -1) > ($bestPercentile ?? -1))) {
                            $bestScore = $score->score;
                            $bestPercentile = $score->percentile;
                        }
                    }

                    $finding->forceFill([
                        'is_kev' => $isKev,
                        'epss_score' => $bestScore,
                        'epss_percentile' => $bestPercentile,
                    ])->save();
                }
            });
    }
}
