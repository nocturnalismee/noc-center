<?php

namespace Tests\Feature\Ui;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class UsageRingTest extends TestCase
{
    public function test_it_renders_a_forty_pixel_ring_with_the_percentage_inside(): void
    {
        $html = (string) Blade::render(
            '<x-ui.usage-ring label="CPU" :value="42" />'
        );

        $this->assertStringContainsString('usage-ring', $html);
        $this->assertStringContainsString('usage-ring--ok', $html);
        $this->assertStringContainsString('h-10 w-10', $html);
        $this->assertStringContainsString('data-usage-ring="ok"', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
        $this->assertStringContainsString('pathLength="100"', $html);
        $this->assertStringContainsString('stroke-dasharray="100"', $html);
        $this->assertStringContainsString('stroke-dashoffset="58"', $html);
        $this->assertStringContainsString('>42%</span>', $html);
        $this->assertStringNotContainsString('Warning threshold', $html);
    }

    public function test_fixed_band_boundaries_map_to_the_semantic_tone_and_sr_state(): void
    {
        $cases = [
            [49, 'ok', null],
            [50, 'warning', 'Warning threshold'],
            [79, 'warning', 'Warning threshold'],
            [80, 'critical', 'Critical threshold'],
        ];

        foreach ($cases as [$value, $tone, $state]) {
            $html = (string) Blade::render(
                '<x-ui.usage-ring label="Memory" :value="'.$value.'" />'
            );

            $this->assertStringContainsString('usage-ring--'.$tone, $html, (string) $value);
            $this->assertStringContainsString('data-usage-ring="'.$tone.'"', $html, (string) $value);
            $this->assertStringContainsString((string) $value.'%', $html);

            if ($state === null) {
                $this->assertStringNotContainsString('threshold</span>', $html);
            } else {
                $this->assertStringContainsString($state, $html);
            }
        }
    }

    public function test_fractional_values_follow_the_displayed_percentage_band(): void
    {
        $justBelow = (string) Blade::render('<x-ui.usage-ring label="CPU" :value="49.4" />');
        $justAt = (string) Blade::render('<x-ui.usage-ring label="CPU" :value="49.6" />');
        $justBelowCritical = (string) Blade::render('<x-ui.usage-ring label="CPU" :value="79.4" />');
        $justAtCritical = (string) Blade::render('<x-ui.usage-ring label="CPU" :value="79.6" />');

        $this->assertStringContainsString('data-usage-ring="ok"', $justBelow);
        $this->assertStringContainsString('>49%</span>', $justBelow);
        $this->assertStringContainsString('data-usage-ring="warning"', $justAt);
        $this->assertStringContainsString('>50%</span>', $justAt);
        $this->assertStringContainsString('data-usage-ring="warning"', $justBelowCritical);
        $this->assertStringContainsString('>79%</span>', $justBelowCritical);
        $this->assertStringContainsString('data-usage-ring="critical"', $justAtCritical);
        $this->assertStringContainsString('>80%</span>', $justAtCritical);
    }

    public function test_missing_values_render_an_em_dash_without_a_ring(): void
    {
        $html = (string) Blade::render(
            '<x-ui.usage-ring label="Disk" :value="null" />'
        );

        $this->assertStringContainsString('—', $html);
        $this->assertStringNotContainsString('<svg', $html);
        $this->assertStringNotContainsString('usage-ring--', $html);
    }

    public function test_edge_values_clamp_the_arc_and_show_label_option_is_visible(): void
    {
        $zero = (string) Blade::render(
            '<x-ui.usage-ring label="CPU" :value="0" />'
        );
        $full = (string) Blade::render(
            '<x-ui.usage-ring label="CPU" :value="100" show-label />'
        );

        $this->assertStringContainsString('stroke-dashoffset="100"', $zero);
        $this->assertStringContainsString('stroke-dashoffset="0"', $full);
        $this->assertStringContainsString('>CPU</span>', $full);
    }
}
