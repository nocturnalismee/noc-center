<?php

namespace Tests\Unit\Services\Vulnerabilities;

use App\Services\Vulnerabilities\OvalParser;
use Tests\TestCase;

class OvalParserTest extends TestCase
{
    public function test_parser_extracts_definitions_criteria_and_skips_unsupported_tests(): void
    {
        $result = app(OvalParser::class)->parseFile(base_path('tests/Fixtures/oval/cloudlinux-9.xml'));

        $this->assertSame('5.10', $result['schema_version']);
        $this->assertSame(3, $result['definition_count']);
        $this->assertSame(1, $result['skipped_count']);

        $definitions = collect($result['definitions'])->keyBy('definition_id');
        $supported = $definitions['oval:org.cloudlinux.clsa:def:2026118078'];
        $this->assertFalse($supported['skipped']);
        $this->assertSame('CLSA-2026:118078', $supported['advisory_id']);
        $this->assertSame('high', $supported['severity']);
        $this->assertSame(['CVE-2026-1180'], $supported['cve_ids']);
        $this->assertNotNull($supported['cvss_score']);
        $this->assertSame('AND', $supported['criteria']['operator']);
        $this->assertCount(2, $supported['criteria']['children']);
        $this->assertSame('rpminfo_test', $supported['criteria']['children'][0]['test']['kind']);
        $this->assertSame('openssl', $supported['criteria']['children'][0]['test']['object']['name']);
        $this->assertSame('less than', $supported['criteria']['children'][0]['test']['state']['evr']['operation']);

        $skipped = $definitions['oval:org.cloudlinux.clsa:def:2026120002'];
        $this->assertTrue($skipped['skipped']);
        $this->assertStringContainsString('unsupported', $skipped['skip_reason']);
        $this->assertSame(1, $result['skipped_reasons']['unsupported_test'] ?? 0);
    }

    public function test_parser_preserves_negate_and_flags_missing_or_unsupported_criteria(): void
    {
        $supported = app(OvalParser::class)->parseFile(base_path('tests/Fixtures/oval/supported-edge-cases.xml'));
        $definitions = collect($supported['definitions'])->keyBy('definition_id');
        $negate = $definitions['oval:org.cloudlinux.clsa:def:2026130001'];
        $this->assertTrue($negate['criteria']['children'][1]['negate']);
        $this->assertSame(0, $supported['skipped_count']);

        $unsupported = app(OvalParser::class)->parseFile(base_path('tests/Fixtures/oval/unsupported-cases.xml'));
        $this->assertSame(3, $unsupported['definition_count']);
        $this->assertSame(3, $unsupported['skipped_count']);
        $this->assertSame(1, $unsupported['skipped_reasons']['unsupported_criteria'] ?? 0);
        $this->assertSame(1, $unsupported['skipped_reasons']['missing_criteria'] ?? 0);
        $this->assertSame(1, $unsupported['skipped_reasons']['unsupported_state'] ?? 0);

        $byId = collect($unsupported['definitions'])->keyBy('definition_id');
        $this->assertTrue($byId['oval:org.cloudlinux.clsa:def:2026140001']['skipped']);
        $this->assertSame('unsupported criteria element', $byId['oval:org.cloudlinux.clsa:def:2026140001']['skip_reason']);
        $this->assertSame('missing criteria', $byId['oval:org.cloudlinux.clsa:def:2026140002']['skip_reason']);
        $this->assertSame('unsupported test state', $byId['oval:org.cloudlinux.clsa:def:2026140003']['skip_reason']);
    }

    public function test_invalid_xml_throws_without_partial_output(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'oval');
        file_put_contents($path, '<oval_definitions><definitions>');

        try {
            $this->expectException(\RuntimeException::class);
            app(OvalParser::class)->parseFile($path);
        } finally {
            @unlink($path);
        }
    }
}
