<?php

namespace App\Support\Vulnerabilities;

final class OsvAdvisoryParser
{
    private const CVE_PATTERN = '/^CVE-\d{4}-\d{4,}$/i';

    /**
     * @param  array<string, mixed>  $raw
     * @return array{advisory_id:string,title:string,description:string,severity:string,cvss_score:?float,cve_ids:list<string>,references:list<string>,raw:array<string,mixed>}
     */
    public function parse(array $raw): array
    {
        $advisoryId = trim((string) ($raw['id'] ?? ''));
        $title = trim((string) ($raw['summary'] ?? ''));
        $description = trim((string) ($raw['details'] ?? ''));

        if ($advisoryId === '') {
            $advisoryId = 'unknown';
        }

        if ($title === '') {
            $title = $advisoryId;
        }

        if ($description === '') {
            $description = $title;
        }

        $cveIds = [];

        if (preg_match(self::CVE_PATTERN, $advisoryId)) {
            $cveIds[] = strtoupper($advisoryId);
        }

        foreach (['aliases', 'related'] as $field) {
            $values = $raw[$field] ?? [];

            if (! is_array($values)) {
                continue;
            }

            foreach ($values as $value) {
                if (is_string($value) && preg_match(self::CVE_PATTERN, trim($value))) {
                    $cveIds[] = strtoupper(trim($value));
                }
            }
        }

        $cveIds = array_values(array_unique($cveIds));
        sort($cveIds);

        $cvssScore = null;
        $rating = $this->explicitRating($raw);

        foreach ($raw['severity'] ?? [] as $severity) {
            if (! is_array($severity)) {
                continue;
            }

            $type = strtoupper(trim((string) ($severity['type'] ?? '')));
            $value = trim((string) ($severity['score'] ?? ''));

            if ($cvssScore === null && str_starts_with($type, 'CVSS_V3')) {
                $cvssScore = Cvss3Calculator::score($value);
            }

            if ($rating === null && $value !== '' && ! str_starts_with($value, 'CVSS:')) {
                $rating = $value;
            }
        }

        $severityLabel = $this->normalizeRating($rating);

        if ($severityLabel === null) {
            $severityLabel = $cvssScore === null ? 'unknown' : $this->severityFromScore($cvssScore);
        }

        $references = [];

        foreach ($raw['references'] ?? [] as $reference) {
            $url = is_array($reference) ? ($reference['url'] ?? null) : $reference;

            if (is_string($url) && trim($url) !== '') {
                $references[] = trim($url);
            }
        }

        $references = array_values(array_unique($references));

        return [
            'advisory_id' => $advisoryId,
            'title' => $title,
            'description' => $description,
            'severity' => $severityLabel,
            'cvss_score' => $cvssScore,
            'cve_ids' => $cveIds,
            'references' => $references,
            'raw' => $raw,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    public function fixedVersion(
        array $raw,
        string $ecosystem,
        string $packageName,
        string $installedVersion,
        string $family
    ): ?string {
        $candidates = [];

        foreach ($raw['affected'] ?? [] as $affected) {
            if (! is_array($affected)) {
                continue;
            }

            $package = $affected['package'] ?? null;

            if (! is_array($package)) {
                continue;
            }

            $packageEcosystem = (string) ($package['ecosystem'] ?? '');
            $name = (string) ($package['name'] ?? '');

            if (! $this->ecosystemMatches($packageEcosystem, $ecosystem) || strcasecmp($name, $packageName) !== 0) {
                continue;
            }

            foreach ($affected['ranges'] ?? [] as $range) {
                if (! is_array($range)) {
                    continue;
                }

                // OSV GIT/SEMVER ranges use commit hashes or versions that are
                // not comparable with installed OS package versions.
                if (strtoupper(trim((string) ($range['type'] ?? ''))) !== 'ECOSYSTEM') {
                    continue;
                }

                $events = $range['events'] ?? [];

                if (! is_array($events)) {
                    continue;
                }

                $introduced = [];

                foreach ($events as $event) {
                    if (is_array($event) && array_key_exists('introduced', $event)) {
                        $introduced[] = (string) $event['introduced'];
                    }
                }

                foreach ($events as $event) {
                    if (! is_array($event) || ! array_key_exists('fixed', $event)) {
                        continue;
                    }

                    $fixed = trim((string) $event['fixed']);

                    if ($fixed === '' || VersionComparator::compare($family, $installedVersion, $fixed) >= 0) {
                        continue;
                    }

                    $applicable = $introduced === [];

                    foreach ($introduced as $start) {
                        if ($start === '0' || VersionComparator::compare($family, $start, $installedVersion) <= 0) {
                            $applicable = true;
                            break;
                        }
                    }

                    if ($applicable) {
                        $candidates[] = $fixed;
                    }
                }
            }
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, fn (string $left, string $right): int => VersionComparator::compare($family, $left, $right));

        return $candidates[0];
    }

    private function ecosystemMatches(string $actual, string $requested): bool
    {
        if ($actual === $requested) {
            return true;
        }

        return str_starts_with($requested, 'Ubuntu:') && str_starts_with($actual, $requested.':');
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function explicitRating(array $raw): ?string
    {
        $candidates = [];

        if (is_string($raw['database_specific']['severity'] ?? null)) {
            $candidates[] = $raw['database_specific']['severity'];
        }

        foreach ($raw['affected'] ?? [] as $affected) {
            if (! is_array($affected)) {
                continue;
            }

            if (is_string($affected['ecosystem_specific']['severity'] ?? null)) {
                $candidates[] = $affected['ecosystem_specific']['severity'];
            }

            if (is_string($affected['database_specific']['severity'] ?? null)) {
                $candidates[] = $affected['database_specific']['severity'];
            }
        }

        foreach ($candidates as $candidate) {
            if ($this->normalizeRating($candidate) !== null) {
                return $candidate;
            }
        }

        return null;
    }

    private function normalizeRating(?string $rating): ?string
    {
        if ($rating === null) {
            return null;
        }

        return match (strtolower(trim($rating))) {
            'critical' => 'critical',
            'high', 'important' => 'high',
            'moderate', 'medium' => 'medium',
            'low', 'negligible' => 'low',
            default => null,
        };
    }

    private function severityFromScore(float $score): string
    {
        if ($score >= 9.0) {
            return 'critical';
        }

        if ($score >= 7.0) {
            return 'high';
        }

        if ($score >= 4.0) {
            return 'medium';
        }

        return $score > 0 ? 'low' : 'unknown';
    }
}
