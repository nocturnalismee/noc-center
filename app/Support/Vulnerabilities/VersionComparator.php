<?php

namespace App\Support\Vulnerabilities;

use InvalidArgumentException;

final class VersionComparator
{
    public static function compare(string $family, string $a, string $b): int
    {
        return match ($family) {
            'rpm' => self::compareRpm($a, $b),
            'deb' => self::compareDeb($a, $b),
            default => throw new InvalidArgumentException("Unsupported version family [{$family}]."),
        };
    }

    private static function compareRpm(string $a, string $b): int
    {
        [$epochA, $versionA, $releaseA] = self::splitRpm($a);
        [$epochB, $versionB, $releaseB] = self::splitRpm($b);

        if ($epochA !== $epochB) {
            return $epochA <=> $epochB;
        }

        $version = self::rpmvercmp($versionA, $versionB);

        if ($version !== 0) {
            return $version;
        }

        return self::rpmvercmp($releaseA, $releaseB);
    }

    /**
     * @return array{0:int,1:string,2:string}
     */
    private static function splitRpm(string $version): array
    {
        $epoch = 0;

        if (($colon = strpos($version, ':')) !== false) {
            $epochPart = substr($version, 0, $colon);

            if ($epochPart !== '' && ctype_digit($epochPart)) {
                $epoch = (int) $epochPart;
            }

            $version = substr($version, $colon + 1);
        }

        $release = '';

        if (($dash = strrpos($version, '-')) !== false) {
            $release = substr($version, $dash + 1);
            $version = substr($version, 0, $dash);
        }

        return [$epoch, $version, $release];
    }

    private static function rpmvercmp(string $a, string $b): int
    {
        $lengthA = strlen($a);
        $lengthB = strlen($b);
        $indexA = 0;
        $indexB = 0;

        while ($indexA < $lengthA || $indexB < $lengthB) {
            while ($indexA < $lengthA && ! ctype_alnum($a[$indexA]) && $a[$indexA] !== '~' && $a[$indexA] !== '^') {
                $indexA++;
            }

            while ($indexB < $lengthB && ! ctype_alnum($b[$indexB]) && $b[$indexB] !== '~' && $b[$indexB] !== '^') {
                $indexB++;
            }

            if (($indexA < $lengthA && $a[$indexA] === '~') || ($indexB < $lengthB && $b[$indexB] === '~')) {
                if ($indexA >= $lengthA || $a[$indexA] !== '~') {
                    return 1;
                }

                if ($indexB >= $lengthB || $b[$indexB] !== '~') {
                    return -1;
                }

                $indexA++;
                $indexB++;

                continue;
            }

            if (($indexA < $lengthA && $a[$indexA] === '^') || ($indexB < $lengthB && $b[$indexB] === '^')) {
                $caretA = $indexA < $lengthA && $a[$indexA] === '^';
                $caretB = $indexB < $lengthB && $b[$indexB] === '^';

                if ($caretA && $caretB) {
                    $indexA++;
                    $indexB++;

                    continue;
                }

                if ($caretA) {
                    return $indexB >= $lengthB ? 1 : -1;
                }

                return $indexA >= $lengthA ? -1 : 1;
            }

            if ($indexA >= $lengthA || $indexB >= $lengthB) {
                break;
            }

            $numericA = ctype_digit($a[$indexA]);
            $numericB = ctype_digit($b[$indexB]);

            $startA = $indexA;
            $startB = $indexB;

            if ($numericA) {
                while ($indexA < $lengthA && ctype_digit($a[$indexA])) {
                    $indexA++;
                }
            } else {
                while ($indexA < $lengthA && ctype_alpha($a[$indexA])) {
                    $indexA++;
                }
            }

            if ($numericB) {
                while ($indexB < $lengthB && ctype_digit($b[$indexB])) {
                    $indexB++;
                }
            } else {
                while ($indexB < $lengthB && ctype_alpha($b[$indexB])) {
                    $indexB++;
                }
            }

            $partA = substr($a, $startA, $indexA - $startA);
            $partB = substr($b, $startB, $indexB - $startB);

            if ($numericA !== $numericB) {
                return $numericA ? 1 : -1;
            }

            if ($numericA) {
                $partA = ltrim($partA, '0');
                $partB = ltrim($partB, '0');

                if ($partA === '') {
                    $partA = '0';
                }

                if ($partB === '') {
                    $partB = '0';
                }

                if (strlen($partA) !== strlen($partB)) {
                    return strlen($partA) <=> strlen($partB);
                }
            }

            $segment = strcmp($partA, $partB);

            if ($segment !== 0) {
                return $segment < 0 ? -1 : 1;
            }
        }

        if ($indexA >= $lengthA && $indexB >= $lengthB) {
            return 0;
        }

        return $indexA >= $lengthA ? -1 : 1;
    }

    private static function compareDeb(string $a, string $b): int
    {
        [$epochA, $upstreamA, $revisionA] = self::splitDeb($a);
        [$epochB, $upstreamB, $revisionB] = self::splitDeb($b);

        if ($epochA !== $epochB) {
            return $epochA <=> $epochB;
        }

        $upstream = self::debvercmp($upstreamA, $upstreamB);

        if ($upstream !== 0) {
            return $upstream;
        }

        return self::debvercmp($revisionA, $revisionB);
    }

    /**
     * @return array{0:int,1:string,2:string}
     */
    private static function splitDeb(string $version): array
    {
        $epoch = 0;

        if (($colon = strpos($version, ':')) !== false) {
            $epochPart = substr($version, 0, $colon);

            if ($epochPart !== '' && ctype_digit($epochPart)) {
                $epoch = (int) $epochPart;
            }

            $version = substr($version, $colon + 1);
        }

        $revision = '';

        if (($dash = strrpos($version, '-')) !== false) {
            $revision = substr($version, $dash + 1);
            $version = substr($version, 0, $dash);
        }

        return [$epoch, $version, $revision];
    }

    private static function debvercmp(string $a, string $b): int
    {
        $lengthA = strlen($a);
        $lengthB = strlen($b);
        $indexA = 0;
        $indexB = 0;

        while ($indexA < $lengthA || $indexB < $lengthB) {
            while (
                ($indexA < $lengthA && ! ctype_digit($a[$indexA]))
                || ($indexB < $lengthB && ! ctype_digit($b[$indexB]))
            ) {
                $charA = $indexA < $lengthA ? self::debOrder($a[$indexA]) : 0;
                $charB = $indexB < $lengthB ? self::debOrder($b[$indexB]) : 0;

                if ($charA !== $charB) {
                    return $charA <=> $charB;
                }

                $indexA++;
                $indexB++;
            }

            while ($indexA < $lengthA && $a[$indexA] === '0') {
                $indexA++;
            }

            while ($indexB < $lengthB && $b[$indexB] === '0') {
                $indexB++;
            }

            $startA = $indexA;
            $startB = $indexB;

            while ($indexA < $lengthA && ctype_digit($a[$indexA])) {
                $indexA++;
            }

            while ($indexB < $lengthB && ctype_digit($b[$indexB])) {
                $indexB++;
            }

            $lengthPartA = $indexA - $startA;
            $lengthPartB = $indexB - $startB;

            if ($lengthPartA !== $lengthPartB) {
                return $lengthPartA <=> $lengthPartB;
            }

            if ($lengthPartA > 0) {
                $part = strcmp(substr($a, $startA, $lengthPartA), substr($b, $startB, $lengthPartB));

                if ($part !== 0) {
                    return $part < 0 ? -1 : 1;
                }
            }
        }

        return 0;
    }

    private static function debOrder(string $char): int
    {
        if (ctype_digit($char)) {
            return 0;
        }

        if ($char === '~') {
            return -1;
        }

        if (ctype_alpha($char)) {
            return ord($char);
        }

        return ord($char) + 256;
    }
}
