<?php

namespace Tests\Unit\Support\Vulnerabilities;

use App\Support\Vulnerabilities\VersionComparator;
use Tests\TestCase;

class VersionComparatorTest extends TestCase
{
    public function test_rpm_versions_are_compared_as_evr(): void
    {
        $this->assertSame(0, VersionComparator::compare('rpm', '1.0-1', '1.0-1'));
        $this->assertSame(-1, VersionComparator::compare('rpm', '1.0', '1.1'));
        $this->assertSame(1, VersionComparator::compare('rpm', '1.10', '1.2'));
        $this->assertSame(-1, VersionComparator::compare('rpm', '1.0~rc1', '1.0'));
        $this->assertSame(1, VersionComparator::compare('rpm', '1:1.0', '2.0'));
        $this->assertSame(0, VersionComparator::compare('rpm', '0:1.0', '1.0'));
        $this->assertSame(1, VersionComparator::compare('rpm', '1.0-2', '1.0-1'));
        $this->assertSame(1, VersionComparator::compare('rpm', '2.0^git1', '2.0'));
        $this->assertSame(1, VersionComparator::compare('rpm', '1:3.0.5-1.el9', '1:3.0.1-41.el9'));
    }

    public function test_debian_versions_are_compared_with_dpkg_rules(): void
    {
        $this->assertSame(0, VersionComparator::compare('deb', '1.0-1', '1.0-1'));
        $this->assertSame(-1, VersionComparator::compare('deb', '1.0~rc1', '1.0'));
        $this->assertSame(1, VersionComparator::compare('deb', '1.0+deb12u1', '1.0'));
        $this->assertSame(1, VersionComparator::compare('deb', '1.0-2', '1.0-1'));
        $this->assertSame(-1, VersionComparator::compare('deb', '1.0-1', '1.0-10'));
        $this->assertSame(1, VersionComparator::compare('deb', '1:1.0', '2.0'));
        $this->assertSame(0, VersionComparator::compare('deb', '0:1.0', '1.0'));
        $this->assertSame(1, VersionComparator::compare('deb', '3.0.13-1~deb12u1', '3.0.11-1~deb12u2'));
    }
}
