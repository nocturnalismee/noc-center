<?php

namespace App\Support\Vulnerabilities;

final class OsvEcosystemResolver
{
    /**
     * @param  array<string, mixed>  $system
     * @return array{ecosystem:?string,coverage:string,reason:?string}
     */
    public static function resolve(array $system): array
    {
        $id = strtolower(trim((string) ($system['os_id'] ?? '')));
        $version = trim((string) ($system['os_version'] ?? ''));

        if ($id === '' || $version === '') {
            return self::result(null, 'unsupported', 'OS distribution metadata is incomplete.');
        }

        return match ($id) {
            'ubuntu' => self::ubuntu($version),
            'debian' => self::debian($version),
            'almalinux' => self::almalinux($version),
            'rocky', 'rocky linux' => self::rocky($version),
            'rhel' => self::result(
                'Red Hat:enterprise_linux:'.$version,
                'limited',
                'RHEL OSV coverage is incomplete; results may omit advisories.'
            ),
            'cloudlinux' => self::result(
                null,
                'unsupported',
                'CloudLinux packages are evaluated through the CloudLinux OVAL feed, not OSV.'
            ),
            default => self::result(null, 'unsupported', "Unsupported distribution [{$id}] for OSV matching."),
        };
    }

    /**
     * @return array{ecosystem:?string,coverage:string,reason:?string}
     */
    private static function ubuntu(string $version): array
    {
        if (! preg_match('/^(\d+\.\d+)/', $version, $matches)) {
            return self::result(null, 'unsupported', 'Ubuntu release version is not recognised.');
        }

        return self::result('Ubuntu:'.$matches[1], 'full', null);
    }

    /**
     * @return array{ecosystem:?string,coverage:string,reason:?string}
     */
    private static function debian(string $version): array
    {
        if (! preg_match('/^(\d+)/', $version, $matches)) {
            return self::result(null, 'unsupported', 'Debian release version is not recognised.');
        }

        return self::result('Debian:'.$matches[1], 'full', null);
    }

    /**
     * @return array{ecosystem:?string,coverage:string,reason:?string}
     */
    private static function almalinux(string $version): array
    {
        if (! preg_match('/^(\d+)/', $version, $matches)) {
            return self::result(null, 'unsupported', 'AlmaLinux release version is not recognised.');
        }

        return self::result('AlmaLinux:'.$matches[1], 'full', null);
    }

    /**
     * @return array{ecosystem:?string,coverage:string,reason:?string}
     */
    private static function rocky(string $version): array
    {
        if (! preg_match('/^(\d+)/', $version, $matches)) {
            return self::result(null, 'unsupported', 'Rocky Linux release version is not recognised.');
        }

        return self::result('Rocky Linux:'.$matches[1], 'full', null);
    }

    /**
     * @return array{ecosystem:?string,coverage:string,reason:?string}
     */
    private static function result(?string $ecosystem, string $coverage, ?string $reason): array
    {
        return [
            'ecosystem' => $ecosystem,
            'coverage' => $coverage,
            'reason' => $reason,
        ];
    }
}
