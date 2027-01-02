<?php

namespace Tests\Feature\Ui;

use App\Livewire\Settings\AlertSettings;
use App\Models\User;
use App\Services\SettingsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AlertSettingsLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_alert_settings_groups_rules_with_anchors_summaries_and_unsaved_state(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $html = $this->actingAs($admin)->get('/settings/alerts')->assertOk()->getContent();

        foreach (['#alert-rules', '#alert-email', '#alert-telegram'] as $anchor) {
            $this->assertStringContainsString('href="'.$anchor.'"', $html);
            $this->assertStringContainsString('id="'.ltrim($anchor, '#').'"', $html);
        }

        $this->assertMatchesRegularExpression(
            '/<a[^>]*href="#alert-rules"[^>]*aria-current="location"[^>]*>/s',
            $html,
        );

        $this->assertStringContainsString('data-unsaved-bar', $html);
        $this->assertStringContainsString('No unsaved changes', $html);
        $this->assertStringContainsString('Unsaved changes', $html);
        $this->assertStringContainsString('data-sticky-actions', $html);

        $expected = [
            'availability' => [
                'heading' => 'Availability',
                'count' => '2 of 2 rules enabled',
                'labels' => ['Server Offline', 'Server Stale'],
            ],
            'resource-pressure' => [
                'heading' => 'Resource pressure',
                'count' => '5 of 5 rules enabled',
                'labels' => ['CPU High', 'Memory High', 'Disk High', 'Inode High', 'Load High'],
            ],
            'hardware-and-services' => [
                'heading' => 'Hardware and services',
                'count' => '5 of 5 rules enabled',
                'labels' => ['SMART Failed', 'SMART Warning', 'Service Down', 'MySQL Unreachable', 'Quota Exceeded'],
            ],
            'modules-and-security' => [
                'heading' => 'Modules and security',
                'count' => '1 of 2 rules enabled',
                'labels' => ['Module Cache Stale', 'Security Disabled'],
            ],
        ];

        preg_match_all('/<details[^>]*data-rule-group="([^"]+)"[^>]*>(.*?)<\/details>/s', $html, $matches, PREG_SET_ORDER);

        $this->assertCount(4, $matches, 'Expected four native details rule groups.');

        $groups = [];

        foreach ($matches as $match) {
            $groups[$match[1]] = $match[2];
        }

        foreach ($expected as $key => $group) {
            $this->assertArrayHasKey($key, $groups, "Missing {$group['heading']} group.");
            $body = $groups[$key];

            $this->assertStringContainsString($group['heading'], $body);
            $this->assertStringContainsString($group['count'], $body);

            $previous = -1;

            foreach ($group['labels'] as $label) {
                $count = preg_match_all('/>\s*'.preg_quote($label, '/').'\s*</', $body);
                $this->assertSame(1, $count, "{$label} must appear once in {$group['heading']}.");
                $this->assertSame(1, substr_count($html, $label), "{$label} must appear once on the page.");

                $position = strpos($body, $label);
                $this->assertGreaterThan($previous, $position, "{$label} is out of order in {$group['heading']}.");
                $previous = $position;
            }
        }
    }

    public function test_invalid_cpu_warning_opens_the_resource_pressure_group_and_marks_the_invalid_field(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $component = Livewire::test(AlertSettings::class)
            ->set('rules.cpu_high.warning', 120)
            ->call('save')
            ->assertHasErrors(['rules.cpu_high.warning'])
            ->assertSee('Thresholds must be between 0 and 100.');

        $html = $component->html();

        preg_match('/<details[^>]*data-rule-group="resource-pressure"[^>]*>/', $html, $groupMatch);
        $this->assertNotEmpty($groupMatch, 'Resource pressure group markup is missing.');
        $this->assertStringContainsString('data-has-error="true"', $groupMatch[0]);
        $this->assertMatchesRegularExpression('/\sopen(?:\s|>|=)/', $groupMatch[0]);

        preg_match('/<input[^>]*id="rule-cpu_high-warning"[^>]*>/', $html, $inputMatch);
        $this->assertNotEmpty($inputMatch, 'CPU warning input markup is missing.');
        $this->assertStringContainsString('aria-invalid="true"', $inputMatch[0]);

        $this->assertStringContainsString('data-error-focus', $html);
        $this->assertMatchesRegularExpression(
            '/data-error-focus[^>]*x-init="[^"]*\$nextTick[^"]*focus\(\)/s',
            $html,
        );
    }

    public function test_valid_alert_settings_still_save_and_clear_the_status_message(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        Livewire::test(AlertSettings::class)
            ->set('rules.cpu_high.warning', 88)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('statusMessage', 'Alert settings saved.')
            ->assertSee('Alert settings saved.');

        $this->assertSame(88, app(SettingsRepository::class)->get('alerts.rules.cpu_high.warning'));
    }

    public function test_clearing_the_telegram_token_uses_an_inline_confirmation_instead_of_a_native_dialog(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $repository = app(SettingsRepository::class);
        $repository->set('alerts.channels.telegram.bot_token', '123456:secret-token', 'string', true);

        $component = Livewire::test(AlertSettings::class)
            ->assertDontSee('wire:confirm', false)
            ->assertSee('wire:click="startClearToken"', false)
            ->assertDontSee('Clear the Telegram bot token?');

        $component->call('startClearToken')
            ->assertSet('confirmingClearToken', true)
            ->assertSee('Clear the Telegram bot token?')
            ->assertSee('wire:click="clearToken"', false)
            ->assertSee('wire:click="cancelClearToken"', false)
            ->call('cancelClearToken')
            ->assertSet('confirmingClearToken', false);

        $this->assertTrue($repository->hasSecret('alerts.channels.telegram.bot_token'));
    }
}
