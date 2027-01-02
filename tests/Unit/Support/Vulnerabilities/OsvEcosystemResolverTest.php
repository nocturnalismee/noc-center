<?php

namespace Tests\Unit\Support\Vulnerabilities;

use App\Support\Vulnerabilities\OsvEcosystemResolver;
use Tests\TestCase;

class OsvEcosystemResolverTest extends TestCase
{
    public function test_maps_supported_distributions_to_versioned_osv_ecosystems(): void
    {
        $this->assertSame([
            'ecosystem' => 'Ubuntu:22.04',
            'coverage' => 'full',
            'reason' => null,
        ], OsvEcosystemResolver::resolve(['os_id' => 'ubuntu', 'os_version' => '22.04']));

        $this->assertSame([
            'ecosystem' => 'Debian:12',
            'coverage' => 'full',
            'reason' => null,
        ], OsvEcosystemResolver::resolve(['os_id' => 'debian', 'os_version' => '12']));

        $this->assertSame([
            'ecosystem' => 'AlmaLinux:9',
            'coverage' => 'full',
            'reason' => null,
        ], OsvEcosystemResolver::resolve(['os_id' => 'almalinux', 'os_version' => '9.4']));

        $this->assertSame([
            'ecosystem' => 'Rocky Linux:8',
            'coverage' => 'full',
            'reason' => null,
        ], OsvEcosystemResolver::resolve([
            'os_id' => 'rocky',
            'os_id_like' => 'rhel centos fedora',
            'os_version' => '8.10',
        ]));
    }

    public function test_rhel_is_limited_and_cloudlinux_is_left_for_oval(): void
    {
        $rhel = OsvEcosystemResolver::resolve(['os_id' => 'rhel', 'os_version' => '9.4']);

        $this->assertSame('Red Hat:enterprise_linux:9.4', $rhel['ecosystem']);
        $this->assertSame('limited', $rhel['coverage']);
        $this->assertNotNull($rhel['reason']);

        $cloudlinux = OsvEcosystemResolver::resolve(['os_id' => 'cloudlinux', 'os_version' => '8.10']);

        $this->assertNull($cloudlinux['ecosystem']);
        $this->assertSame('unsupported', $cloudlinux['coverage']);
        $this->assertStringContainsString('OVAL', (string) $cloudlinux['reason']);
    }

    public function test_unknown_or_incomplete_systems_are_unsupported(): void
    {
        $unknown = OsvEcosystemResolver::resolve(['os_id' => 'plan9', 'os_version' => '4']);

        $this->assertNull($unknown['ecosystem']);
        $this->assertSame('unsupported', $unknown['coverage']);
        $this->assertNotEmpty($unknown['reason']);

        $missing = OsvEcosystemResolver::resolve(['os_id' => 'ubuntu', 'os_version' => '']);

        $this->assertNull($missing['ecosystem']);
        $this->assertSame('unsupported', $missing['coverage']);
        $this->assertNotEmpty($missing['reason']);
    }
}
