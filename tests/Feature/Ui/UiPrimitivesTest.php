<?php

namespace Tests\Feature\Ui;

use Tests\TestCase;

class UiPrimitivesTest extends TestCase
{
    public function test_page_shells_use_their_reserved_width(): void
    {
        $this->blade('<x-ui.page width="wide">Body</x-ui.page>')
            ->assertSee('page-shell--wide', false)
            ->assertSee('Body');

        $this->blade('<x-ui.page width="document">Doc</x-ui.page>')
            ->assertSee('page-shell--document', false)
            ->assertSee('Doc');
    }

    public function test_page_header_renders_one_heading_and_actions(): void
    {
        $html = (string) $this->blade(
            '<x-ui.page-header title="Alerts" summary="What needs attention"><x-slot:actions><button>Act</button></x-slot:actions></x-ui.page-header>',
        );

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('Alerts', $html);
        $this->assertStringContainsString('What needs attention', $html);
        $this->assertStringContainsString('Act', $html);
    }

    public function test_tabs_expose_label_indicator_and_data_hook(): void
    {
        $this->blade(
            '<x-ui.tabs label="Alert status"><a class="tab" aria-current="page">Open</a></x-ui.tabs>',
        )
            ->assertSee('aria-label="Alert status"', false)
            ->assertSee('data-tabs', false)
            ->assertSee('data-tab-indicator', false)
            ->assertSee('class="tab"', false);
    }

    public function test_copy_button_targets_its_source(): void
    {
        $this->blade('<x-ui.copy-button target="token-box" label="Copy token" />')
            ->assertSee('data-copy-target="token-box"', false)
            ->assertSee('<span data-copy-label>Copy token</span>', false)
            ->assertSee('Copy token');
    }

    public function test_notice_tones_map_to_semantic_border_classes(): void
    {
        $this->blade('<x-ui.notice tone="critical">Broken</x-ui.notice>')
            ->assertSee('border-critical', false)
            ->assertSee('Broken');

        $this->blade('<x-ui.notice tone="success">Saved</x-ui.notice>')
            ->assertSee('border-ok', false);

        $this->blade('<x-ui.notice>Note</x-ui.notice>')
            ->assertSee('border-border', false);
    }

    public function test_table_surface_renders_toolbar_and_body(): void
    {
        $this->blade(
            '<x-ui.table-surface><x-slot:toolbar><span>Filters</span></x-slot:toolbar><table><tr><td>Row</td></tr></table></x-ui.table-surface>',
        )
            ->assertSee('data-table-surface', false)
            ->assertSee('Filters')
            ->assertSee('Row');
    }

    public function test_summary_strip_and_metric_item_render_definition_pairs(): void
    {
        $html = (string) $this->blade(
            '<x-ui.summary-strip><x-ui.metric-item label="Online" value="3/4" meta="75% reporting" /><x-ui.metric-item label="Attention" value="1" meta="1 critical" dot="critical" /></x-ui.summary-strip>',
        );

        $this->assertStringContainsString('<dl', $html);
        $this->assertStringContainsString('<dt', $html);
        $this->assertStringContainsString('<dd', $html);
        $this->assertStringContainsString('Online', $html);
        $this->assertStringContainsString('3/4', $html);
        $this->assertStringContainsString('Attention', $html);
        $this->assertStringContainsString('1 critical', $html);
    }
}
