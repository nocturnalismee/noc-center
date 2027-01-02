<?php

namespace App\Services\Vulnerabilities;

use App\Models\OvalDefinition;
use App\Models\OvalFeed;
use App\Models\ServerInventory;
use App\Models\ServerPackage;
use App\Support\Vulnerabilities\VersionComparator;
use Illuminate\Support\Collection;

class OvalEvaluator
{
    /**
     * @return array{findings:list<array<string,mixed>>,coverage:string,reason:?string}
     */
    public function evaluate(ServerInventory $inventory, OvalFeed $feed): array
    {
        /** @var Collection<int,ServerPackage> $packages */
        $packages = $inventory->packages()->get();
        $findings = [];

        $definitions = OvalDefinition::query()
            ->where('oval_feed_id', $feed->id)
            ->where('skipped', false)
            ->orderBy('id')
            ->get();

        foreach ($definitions as $definition) {
            $criteria = $definition->criteria;
            if (! is_array($criteria)) {
                continue;
            }

            $candidates = [];
            if (! $this->evaluateGroup($criteria, $packages, $candidates)) {
                continue;
            }

            foreach ($candidates as $candidate) {
                $key = implode('|', [
                    $definition->advisory_id,
                    $candidate['package_name'],
                    $candidate['installed_version'],
                ]);
                if (isset($findings[$key])) {
                    continue;
                }
                $findings[$key] = [
                    'advisory_id' => $definition->advisory_id,
                    'package_name' => $candidate['package_name'],
                    'installed_version' => $candidate['installed_version'],
                    'package_arch' => $candidate['package_arch'] ?? null,
                    'fixed_version' => $candidate['fixed_version'] ?? null,
                    'cve_ids' => $definition->cve_ids ?? [],
                    'severity_label' => $definition->severity,
                    'cvss_score' => $definition->cvss_score,
                ];
            }
        }

        $skipped = (int) $feed->skipped_count;
        if ($skipped > 0) {
            return [
                'findings' => array_values($findings),
                'coverage' => 'limited',
                'reason' => "CloudLinux OVAL feed skipped {$skipped} unsupported definitions",
            ];
        }

        return [
            'findings' => array_values($findings),
            'coverage' => 'full',
            'reason' => null,
        ];
    }

    /**
     * @param  array<string,mixed>  $group
     * @param  Collection<int,ServerPackage>  $packages
     * @param  list<array<string,mixed>>  $candidates
     */
    private function evaluateGroup(array $group, Collection $packages, array &$candidates): bool
    {
        $operator = strtoupper($group['operator'] ?? 'AND');
        $children = $group['children'] ?? [];
        if (! is_array($children) || $children === []) {
            return false;
        }

        $matched = $operator === 'OR' ? false : true;
        $groupCandidates = [];

        foreach ($children as $child) {
            if (! is_array($child)) {
                continue;
            }

            $childCandidates = [];
            if (isset($child['test'])) {
                $childMatched = $this->evaluateTest($child['test'], $packages, $childCandidates);
            } elseif (isset($child['children'])) {
                $childMatched = $this->evaluateGroup($child, $packages, $childCandidates);
            } else {
                $childMatched = false;
            }

            if ($operator === 'OR') {
                if ($childMatched) {
                    $matched = true;
                    array_push($groupCandidates, ...$childCandidates);
                }
            } else {
                if (! $childMatched) {
                    $matched = false;
                } else {
                    array_push($groupCandidates, ...$childCandidates);
                }
            }
        }

        if (! $matched) {
            return false;
        }

        foreach ($groupCandidates as $candidate) {
            $candidates[] = $candidate;
        }

        return true;
    }

    /**
     * @param  array<string,mixed>  $test
     * @param  Collection<int,ServerPackage>  $packages
     * @param  list<array<string,mixed>>  $candidates
     */
    private function evaluateTest(array $test, Collection $packages, array &$candidates): bool
    {
        if (($test['supported'] ?? false) !== true) {
            return false;
        }

        $objectName = (string) ($test['object']['name'] ?? '');
        if ($objectName === '') {
            return false;
        }

        /** @var Collection<int,ServerPackage> $matchingName */
        $matchingName = $packages->filter(
            fn (ServerPackage $package): bool => $package->name === $objectName,
        );

        if ($matchingName->isEmpty()) {
            return false;
        }

        $state = is_array($test['state'] ?? null) ? $test['state'] : [];
        $hasEvr = isset($state['evr']);
        $matched = [];
        $anyCandidate = null;

        foreach ($matchingName as $package) {
            if (! $this->packageMatchesState($package, $state)) {
                continue;
            }

            if ($hasEvr) {
                $matched[] = [
                    'package_name' => $package->name,
                    'installed_version' => $package->version,
                    'package_arch' => $package->arch,
                    'fixed_version' => $state['evr']['value'] ?? null,
                ];
            } else {
                $anyCandidate = true;
            }
        }

        $check = strtolower((string) ($test['check'] ?? 'at least one'));
        if ($check === 'none satisfy') {
            return $anyCandidate === null && $matched === [];
        }

        if ($hasEvr) {
            foreach ($matched as $candidate) {
                $candidates[] = $candidate;
            }

            return $matched !== [];
        }

        return $anyCandidate === true;
    }

    /** @param array<string,mixed> $state */
    private function packageMatchesState(ServerPackage $package, array $state): bool
    {
        foreach ($state as $field => $condition) {
            if (! is_array($condition)) {
                continue;
            }

            $value = match ($field) {
                'name' => $package->name,
                'arch' => (string) $package->arch,
                'version' => (string) $package->version,
                'release' => (string) $package->version,
                'epoch' => (string) $package->version,
                'evr' => (string) $package->version,
                'signature_keyid' => null,
                default => null,
            };

            if ($field === 'signature_keyid') {
                continue;
            }

            if ($value === null || ! $this->matchesCondition($value, $condition)) {
                return false;
            }
        }

        return true;
    }

    /** @param array<string,mixed> $condition */
    private function matchesCondition(string $value, array $condition): bool
    {
        $operation = strtolower((string) ($condition['operation'] ?? 'equals'));
        $expected = (string) ($condition['value'] ?? '');

        return match ($operation) {
            'pattern match' => $this->patternMatches($expected, $value),
            'case insensitive equals' => strcasecmp($value, $expected) === 0,
            'not equal' => $value !== $expected,
            'less than' => VersionComparator::compare('rpm', $value, $expected) < 0,
            'less than or equal' => VersionComparator::compare('rpm', $value, $expected) <= 0,
            'greater than' => VersionComparator::compare('rpm', $value, $expected) > 0,
            'greater than or equal' => VersionComparator::compare('rpm', $value, $expected) >= 0,
            default => $value === $expected,
        };
    }

    private function patternMatches(string $pattern, string $value): bool
    {
        $escaped = str_replace('~', '\~', $pattern);

        return @preg_match('~'.$escaped.'~', $value) === 1;
    }
}
