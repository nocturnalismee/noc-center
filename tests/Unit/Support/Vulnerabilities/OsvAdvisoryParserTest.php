<?php

namespace Tests\Unit\Support\Vulnerabilities;

use App\Support\Vulnerabilities\OsvAdvisoryParser;
use Tests\TestCase;

class OsvAdvisoryParserTest extends TestCase
{
    public function test_parses_advisory_metadata_cves_severity_and_references(): void
    {
        $raw = [
            'id' => 'ALSA-2026:118078',
            'summary' => 'php security update',
            'details' => 'Long description of the advisory.',
            'aliases' => ['CVE-2026-150387', 'CVE-2024-8928'],
            'related' => ['CVE-2026-150688', 'GHSA-abcd-1234-wxyz', 'ALSA-2024:0001'],
            'severity' => [[
                'type' => 'CVSS_V3',
                'score' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H',
            ]],
            'references' => [
                ['type' => 'ADVISORY', 'url' => 'https://example.test/advisory'],
                ['type' => 'WEB', 'url' => 'https://example.test/details'],
                ['type' => 'ADVISORY', 'url' => 'https://example.test/advisory'],
            ],
            'database_specific' => ['severity' => 'HIGH'],
        ];

        $parsed = (new OsvAdvisoryParser())->parse($raw);

        $this->assertSame('ALSA-2026:118078', $parsed['advisory_id']);
        $this->assertSame('php security update', $parsed['title']);
        $this->assertSame('Long description of the advisory.', $parsed['description']);
        $this->assertSame('high', $parsed['severity']);
        $this->assertSame(9.8, $parsed['cvss_score']);
        $this->assertSame(
            ['CVE-2024-8928', 'CVE-2026-150387', 'CVE-2026-150688'],
            $parsed['cve_ids']
        );
        $this->assertSame(
            ['https://example.test/advisory', 'https://example.test/details'],
            $parsed['references']
        );
        $this->assertSame($raw, $parsed['raw']);
    }

    public function test_uses_cvss_score_for_severity_when_no_rating_is_given(): void
    {
        $parsed = (new OsvAdvisoryParser())->parse([
            'id' => 'CVE-2026-12345',
            'severity' => [[
                'type' => 'CVSS_V3',
                'score' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:H/A:H',
            ]],
        ]);

        $this->assertSame('CVE-2026-12345', $parsed['advisory_id']);
        $this->assertSame('CVE-2026-12345', $parsed['title']);
        $this->assertSame('critical', $parsed['severity']);
        $this->assertSame(9.8, $parsed['cvss_score']);
        $this->assertSame(['CVE-2026-12345'], $parsed['cve_ids']);
    }

    public function test_selects_fixed_version_from_matching_ecosystem_package_and_range(): void
    {
        $parser = new OsvAdvisoryParser();

        $osv = ['affected' => [
            [
                'package' => ['ecosystem' => 'AlmaLinux:9', 'name' => 'openssl'],
                'ranges' => [[
                    'type' => 'ECOSYSTEM',
                    'events' => [
                        ['introduced' => '0'],
                        ['fixed' => '1:3.0.1-41.el9_0'],
                    ],
                ]],
            ],
            [
                'package' => ['ecosystem' => 'AlmaLinux:9', 'name' => 'curl'],
                'ranges' => [[
                    'type' => 'ECOSYSTEM',
                    'events' => [['fixed' => '8.0.1-1.el9']],
                ]],
            ],
            [
                'package' => ['ecosystem' => 'Debian:12', 'name' => 'openssl'],
                'ranges' => [[
                    'type' => 'ECOSYSTEM',
                    'events' => [['fixed' => '3.0.15-1~deb12u1']],
                ]],
            ],
        ]];

        $this->assertSame(
            '1:3.0.1-41.el9_0',
            $parser->fixedVersion($osv, 'AlmaLinux:9', 'openssl', '1:3.0.1-30.el9', 'rpm')
        );
        $this->assertNull(
            $parser->fixedVersion($osv, 'AlmaLinux:9', 'openssl', '1:3.0.1-41.el9_0', 'rpm')
        );
        $this->assertNull(
            $parser->fixedVersion($osv, 'AlmaLinux:9', 'missing', '1.0', 'rpm')
        );

        $debian = ['affected' => [[
            'package' => ['ecosystem' => 'Debian:12', 'name' => 'openssl'],
            'ranges' => [[
                'type' => 'ECOSYSTEM',
                'events' => [
                    ['introduced' => '0'],
                    ['fixed' => '3.0.15-1~deb12u1'],
                ],
            ]],
        ]]];

        $this->assertSame(
            '3.0.15-1~deb12u1',
            $parser->fixedVersion($debian, 'Debian:12', 'openssl', '3.0.11-1~deb12u2', 'deb')
        );
    }
}
