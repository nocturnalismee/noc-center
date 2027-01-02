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

    public function test_streaming_parser_yields_definitions_without_accumulating_output(): void
    {
        $ids = [];
        $summary = app(OvalParser::class)->parseFileStreaming(
            base_path('tests/Fixtures/oval/cloudlinux-9.xml'),
            function (array $definition) use (&$ids): void {
                $ids[] = $definition['definition_id'];
            },
        );

        $this->assertSame('5.10', $summary['schema_version']);
        $this->assertSame(3, $summary['definition_count']);
        $this->assertSame(1, $summary['skipped_count']);
        $this->assertSame(1, $summary['skipped_reasons']['unsupported_test']);
        $this->assertCount(3, $ids);
        $this->assertContains('oval:org.cloudlinux.clsa:def:2026118078', $ids);
    }

    public function test_parser_handles_large_feed_within_bounded_memory(): void
    {
        $xml = tempnam(sys_get_temp_dir(), 'oval-large-');
        $script = tempnam(sys_get_temp_dir(), 'oval-large-script-');

        try {
            $handle = fopen($xml, 'w');
            $this->assertNotFalse($handle);
            fwrite($handle, '<?xml version="1.0"?><oval_definitions><generator><schema_version>5.10</schema_version></generator><definitions>');
            $definitions = 1200;
            $perDefinition = 25;
            $testCount = $definitions * $perDefinition;

            for ($definition = 0; $definition < $definitions; $definition++) {
                fwrite($handle, '<definition id="oval:test:def:'.$definition.'"><metadata><title>CLSA-2026:'.(100000 + $definition).': package '.$definition.' update</title><description>'.str_repeat('description ', 60).'</description><reference ref_id="CVE-2026-'.(100000 + $definition).'" source="CVE" ref_url="https://example.test/cve/'.$definition.'"/></metadata><criteria operator="AND">');
                for ($index = 0; $index < $perDefinition; $index++) {
                    $test = $definition * $perDefinition + $index;
                    fwrite($handle, '<criterion test_ref="oval:test:tst:'.$test.'" comment="package '.$test.' earlier than"/>');
                }
                fwrite($handle, '</criteria></definition>');
            }

            fwrite($handle, '</definitions><tests>');
            for ($test = 0; $test < $testCount; $test++) {
                fwrite($handle, '<rpminfo_test id="oval:test:tst:'.$test.'" check="at least one" comment="package '.$test.' earlier than"><object object_ref="oval:test:obj:'.($test % 3000).'"/><state state_ref="oval:test:ste:'.($test % 3800).'"/></rpminfo_test>');
            }
            fwrite($handle, '</tests><objects>');
            for ($object = 0; $object < 3000; $object++) {
                fwrite($handle, '<rpminfo_object id="oval:test:obj:'.$object.'"><name>package-'.$object.'</name></rpminfo_object>');
            }
            fwrite($handle, '</objects><states>');
            for ($state = 0; $state < 3800; $state++) {
                fwrite($handle, '<rpminfo_state id="oval:test:ste:'.$state.'"><evr datatype="evr_string" operation="less than">1:1.0-'.$state.'.el9</evr><arch datatype="string" operation="pattern match">x86_64|aarch64</arch></rpminfo_state>');
            }
            fwrite($handle, '</states></oval_definitions>');
            fclose($handle);

            file_put_contents($script, '<?php require '.var_export(base_path('vendor/autoload.php'), true).'; $result = (new App\\Services\\Vulnerabilities\\OvalParser())->parseFile($argv[1]); echo $result["definition_count"], "\\n", $result["skipped_count"], "\\n";');
            $command = escapeshellarg(PHP_BINARY).' -d memory_limit=64M '.escapeshellarg($script).' '.escapeshellarg($xml);
            exec($command.' 2>&1', $output, $exitCode);

            $this->assertSame(0, $exitCode, implode("\n", $output));
            $this->assertSame('1200', trim($output[0] ?? ''));
            $this->assertSame('0', trim($output[1] ?? ''));
        } finally {
            @unlink($xml);
            @unlink($script);
        }
    }
}
