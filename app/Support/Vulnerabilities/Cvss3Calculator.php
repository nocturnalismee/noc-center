<?php

namespace App\Support\Vulnerabilities;

final class Cvss3Calculator
{
    public static function score(string $vector): ?float
    {
        $vector = trim($vector);

        if (! preg_match('/^CVSS:3\.[01]\/(.+)$/', $vector, $matches)) {
            return null;
        }

        $metrics = [];

        foreach (explode('/', $matches[1]) as $part) {
            $pair = explode(':', $part, 2);

            if (count($pair) !== 2) {
                return null;
            }

            $metrics[$pair[0]] = $pair[1];
        }

        $required = ['AV', 'AC', 'PR', 'UI', 'S', 'C', 'I', 'A'];

        foreach ($required as $metric) {
            if (! isset($metrics[$metric])) {
                return null;
            }
        }

        $av = match ($metrics['AV']) {
            'N' => 0.85,
            'A' => 0.62,
            'L' => 0.55,
            'P' => 0.2,
            default => null,
        };

        $ac = match ($metrics['AC']) {
            'L' => 0.77,
            'H' => 0.44,
            default => null,
        };

        $ui = match ($metrics['UI']) {
            'N' => 0.85,
            'R' => 0.62,
            default => null,
        };

        $scope = $metrics['S'];

        if ($scope !== 'U' && $scope !== 'C') {
            return null;
        }

        $pr = match ($metrics['PR']) {
            'N' => 0.85,
            'L' => $scope === 'C' ? 0.68 : 0.62,
            'H' => $scope === 'C' ? 0.5 : 0.27,
            default => null,
        };

        $confidentiality = match ($metrics['C']) {
            'H' => 0.56,
            'L' => 0.22,
            'N' => 0.0,
            default => null,
        };

        $integrity = match ($metrics['I']) {
            'H' => 0.56,
            'L' => 0.22,
            'N' => 0.0,
            default => null,
        };

        $availability = match ($metrics['A']) {
            'H' => 0.56,
            'L' => 0.22,
            'N' => 0.0,
            default => null,
        };

        if ($av === null || $ac === null || $pr === null || $ui === null || $confidentiality === null || $integrity === null || $availability === null) {
            return null;
        }

        $impactBase = 1 - ((1 - $confidentiality) * (1 - $integrity) * (1 - $availability));
        $impact = $scope === 'U'
            ? 6.42 * $impactBase
            : 7.52 * ($impactBase - 0.029) - 3.25 * (($impactBase - 0.02) ** 15);

        if ($impact <= 0) {
            return 0.0;
        }

        $exploitability = 8.22 * $av * $ac * $pr * $ui;
        $base = $scope === 'U'
            ? min($impact + $exploitability, 10.0)
            : min(1.08 * ($impact + $exploitability), 10.0);

        $rounded = ceil($base * 10 - 1e-9) / 10;

        return round(min($rounded, 10.0), 1);
    }
}
