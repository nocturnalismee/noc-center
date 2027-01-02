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
        /** @var Collection<string,Collection<int,ServerPackage>> $packagesByName */
        $packagesByName = $packages->groupBy('name');
        $findings = [];

        $definitions = OvalDefinition::query()
            ->where('oval_feed_id', $feed->id)
            ->where('skipped', false)
            ->orderBy('id')
            ->cursor();

        foreach ($definitions as $definition) {
            $criteria = $definition->criteria;
            if (! is_array($criteria)) {
                continue;
            }

            $candidates = [];
            if (! $this->evaluateGroup($criteria, $packages, $packagesByName, $candidates)) {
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
     * @param  Collection<string,Collection<int,ServerPackage>>  $packagesByName
     * @param  list<array<string,mixed>>  $candidates
     */
    private function evaluateGroup(array $group, Collection $packages, Collection $packagesByName, array &$candidates): bool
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
                $childMatched = $this->evaluateTest(
                    $child['test'],
                    $packages,
                    $packagesByName,
                    $childCandidates,
                    (bool) ($child['negate'] ?? false),
                );
            } elseif (isset($child['children'])) {
                $childMatched = $this->evaluateGroup($child, $packages, $packagesByName, $childCandidates);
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

        if (! empty($group['negate'])) {
            if (! $matched) {
                return true;
            }

            return false;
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
     * @param  Collection<string,Collection<int,ServerPackage>>  $packagesByName
     * @param  list<array<string,mixed>>  $candidates
     */
    private function evaluateTest(
        array $test,
        Collection $packages,
        Collection $packagesByName,
        array &$candidates,
        bool $negate = false,
    ): bool {
        if (($test['supported'] ?? false) !== true) {
            return false;
        }

        $state = is_array($test['state'] ?? null) ? $test['state'] : [];
        $objectName = (string) ($test['object']['name'] ?? '');
        $kind = (string) ($test['kind'] ?? '');

        /** @var Collection<int,ServerPackage> $matchingName */
        $matchingName = $objectName !== ''
            ? ($packagesByName->get($objectName) ?? new Collection())
            : $packages->filter(
                fn (ServerPackage $package): bool => $this->packageMatchesObject($package, $objectName, $kind, $state),
            );

        $hasEvr = isset($state['evr']);
        $matched = [];
        $anyCandidate = false;

        foreach ($matchingName as $package) {
            if (! $this->packageMatchesState($package, $state)) {
                continue;
            }

            $anyCandidate = true;
            if ($hasEvr) {
                $matched[] = [
                    'package_name' => $package->name,
                    'installed_version' => $package->version,
                    'package_arch' => $package->arch,
                    'fixed_version' => $state['evr']['value'] ?? null,
                ];
            }
        }

        if ($hasEvr && $matched === [] && ! $this->isNoneSatisfy($test)) {
            $anyCandidate = false;
        }

        $check = strtolower((string) ($test['check'] ?? 'at least one'));
        $positive = $check === 'none satisfy'
            ? ! $anyCandidate
            : $anyCandidate;

        if ($negate) {
            return ! $positive;
        }

        if (! $positive) {
            return false;
        }

        if ($hasEvr && $check !== 'none satisfy') {
            foreach ($matched as $candidate) {
                $candidates[] = $candidate;
            }
        }

        return true;
    }

    /** @param array<string,mixed> $test */
    private function isNoneSatisfy(array $test): bool
    {
        return strtolower((string) ($test['check'] ?? 'at least one')) === 'none satisfy';
    }

    /**
     * @param  array<string,mixed>  $state
     */
    private function packageMatchesObject(
        ServerPackage $package,
        string $objectName,
        string $kind,
        array $state,
    ): bool {
        if ($objectName !== '') {
            return $package->name === $objectName;
        }

        if ($kind !== 'rpmverifyfile_test') {
            return false;
        }

        $nameCondition = $state['name'] ?? null;
        if (! is_array($nameCondition)) {
            return false;
        }

        return $this->matchesCondition((string) $package->name, $nameCondition);
    }

    /** @param array<string,mixed> $state */
    private function packageMatchesState(ServerPackage $package, array $state): bool
    {
        $parts = $this->splitRpmVersion((string) $package->version);

        foreach ($state as $field => $condition) {
            if (! is_array($condition)) {
                continue;
            }

            if ($field === 'signature_keyid') {
                continue;
            }

            $value = match ($field) {
                'name' => $package->name,
                'arch' => (string) $package->arch,
                'version' => $parts['version'],
                'release' => $parts['release'],
                'epoch' => $parts['epoch'],
                'evr' => (string) $package->version,
                default => null,
            };

            if ($value === null || ! $this->matchesCondition($value, $condition)) {
                return false;
            }
        }

        return true;
    }

    /** @return array{epoch:string,version:string,release:string} */
    private function splitRpmVersion(string $evr): array
    {
        $epoch = '0';
        $rest = $evr;
        $colon = strpos($rest, ':');
        if ($colon !== false) {
            $epoch = substr($rest, 0, $colon);
            $rest = substr($rest, $colon + 1);
        }

        $dash = strrpos($rest, '-');
        if ($dash === false) {
            return ['epoch' => $epoch, 'version' => $rest, 'release' => ''];
        }

        return [
            'epoch' => $epoch,
            'version' => substr($rest, 0, $dash),
            'release' => substr($rest, $dash + 1),
        ];
    }

    /** @param array<string,mixed> $condition */
    private function matchesCondition(string $value, array $condition): bool
    {
        $operation = strtolower(trim((string) ($condition['operation'] ?? 'equals')));
        $expected = (string) ($condition['value'] ?? '');

        return match ($operation) {
            'pattern match' => $this->patternMatches($expected, $value),
            'case insensitive equals' => strcasecmp($value, $expected) === 0,
            'equals' => $value === $expected,
            'not equal' => $value !== $expected,
            'less than' => VersionComparator::compare('rpm', $value, $expected) < 0,
            'less than or equal' => VersionComparator::compare('rpm', $value, $expected) <= 0,
            'greater than' => VersionComparator::compare('rpm', $value, $expected) > 0,
            'greater than or equal' => VersionComparator::compare('rpm', $value, $expected) >= 0,
            default => false,
        };
    }

    private function patternMatches(string $pattern, string $value): bool
    {
        $escaped = str_replace('~', '\~', $pattern);

        return @preg_match('~'.$escaped.'~', $value) === 1;
    }
}
