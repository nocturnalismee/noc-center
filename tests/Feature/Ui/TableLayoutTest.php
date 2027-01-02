<?php

namespace Tests\Feature\Ui;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class TableLayoutTest extends TestCase
{
    public function test_shared_table_css_owns_cell_padding_header_rule_and_row_dividers(): void
    {
        $css = File::get(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression(
            '/\.data-table\s+th,\s*\.data-table\s+td\s*\{[^}]*padding:\s*13px\s+12px/s',
            $css,
            'Data tables need shared cell padding.',
        );
        $this->assertMatchesRegularExpression(
            '/\.data-table\s+thead\s+th\s*\{[^}]*padding-block:\s*11px[^}]*border-bottom:\s*1px solid var\(--border\)/s',
            $css,
            'Table headers need a hairline below and consistent height.',
        );
        $this->assertMatchesRegularExpression(
            '/\.data-table\s+tbody\s+td\s*\{[^}]*border-bottom:\s*1px solid var\(--divider\)/s',
            $css,
            'Data rows need hairline dividers.',
        );
        $this->assertMatchesRegularExpression(
            '/\.data-table\s+th:first-child,\s*\.data-table\s+td:first-child\s*\{[^}]*padding-left:\s*16px/s',
            $css,
            'First columns need inset padding from the table surface edge.',
        );
        $this->assertMatchesRegularExpression(
            '/\.data-table\s+th:last-child,\s*\.data-table\s+td:last-child\s*\{[^}]*padding-right:\s*16px/s',
            $css,
            'Last columns need inset padding from the table surface edge.',
        );
        $this->assertMatchesRegularExpression(
            '/\.data-table\s+tbody\s+tr:last-child\s+td\s*\{[^}]*border-bottom:\s*0/s',
            $css,
            'The last row should not draw a second rule above the surface border.',
        );
    }

    public function test_ledger_tables_declare_widths_for_compact_columns(): void
    {
        $alerts = File::get(resource_path('views/livewire/alerts/index.blade.php'));
        $this->assertStringContainsString('w-[112px]', $alerts);
        $this->assertStringContainsString('w-[136px]', $alerts);
        $this->assertStringContainsString('w-[104px]', $alerts);

        $activity = File::get(resource_path('views/livewire/audit/event-table.blade.php'));
        $this->assertStringContainsString('w-[176px]', $activity);
        $this->assertStringContainsString('w-[192px]', $activity);
        $this->assertStringContainsString('w-[152px]', $activity);
        $this->assertStringContainsString('w-[128px]', $activity);
        $this->assertStringContainsString('w-[220px]', $activity);

        $tokens = File::get(resource_path('views/livewire/servers/tokens.blade.php'));
        $this->assertStringContainsString('w-[132px]', $tokens);
        $this->assertStringContainsString('w-[104px]', $tokens);
        $this->assertStringContainsString('w-[168px]', $tokens);
        $this->assertStringContainsString('w-[148px]', $tokens);
        $this->assertStringContainsString('w-[156px]', $tokens);
        $this->assertStringContainsString('w-[176px]', $tokens);
    }

    public function test_detail_tables_fill_their_section_and_pair_compact_modules(): void
    {
        $panel = File::get(resource_path('views/livewire/servers/tabs/panel.blade.php'));
        $this->assertStringNotContainsString('max-w-[880px]', $panel);
        $this->assertSame(2, substr_count($panel, '<x-ui.table-surface class="mt-2">'));
        $this->assertStringContainsString('w-[40%]', $panel);
        $this->assertStringContainsString('<th scope="col" class="w-[20%] text-center font-medium">Installed</th>', $panel);
        $this->assertStringContainsString('<th scope="col" class="w-[20%] text-center font-medium">Enabled</th>', $panel);
        $this->assertStringContainsString('<th scope="col" class="w-[20%] text-center font-medium">State</th>', $panel);
        $this->assertStringContainsString('<td class="text-center" data-label="State">', $panel);
        $this->assertStringNotContainsString('w-[14%]', $panel);
        $this->assertStringNotContainsString('w-[32%]', $panel);
        $this->assertStringContainsString('w-[92px]', $panel);

        $modules = File::get(resource_path('views/livewire/servers/tabs/modules.blade.php'));
        $this->assertStringNotContainsString('max-w-[900px]', $modules);
        $this->assertStringNotContainsString('max-w-[520px]', $modules);
        $this->assertStringContainsString('<x-ui.table-surface class="mt-2">', $modules);
        $this->assertStringContainsString('grid gap-8 md:grid-cols-2', $modules);
        $this->assertStringContainsString('table-fixed', $modules);
        $this->assertStringContainsString('w-[24%]', $modules);
        $this->assertStringContainsString('w-[17%]', $modules);
        $this->assertStringContainsString('w-[15%]', $modules);
        $this->assertStringContainsString('w-[12%]', $modules);
        $this->assertStringContainsString('w-[160px]', $modules);
    }
}
