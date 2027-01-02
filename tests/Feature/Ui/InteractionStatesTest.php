<?php

namespace Tests\Feature\Ui;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

class InteractionStatesTest extends TestCase
{
    public function test_controls_have_pressed_feedback_and_hover_styles_are_guarded_for_touch(): void
    {
        $css = File::get(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression('/\.primary-button:active\s*\{[^}]+\}/s', $css);
        $this->assertMatchesRegularExpression('/\.secondary-button:active[^{]*\{[^}]+\}/s', $css);
        $this->assertMatchesRegularExpression('/\.nav-link:active\s*\{[^}]+\}/s', $css);
        $this->assertMatchesRegularExpression('/@media \(hover: hover\)\s*\{/s', $css);
        $this->assertStringNotContainsString('.primary-button:hover', $this->outsideHoverMedia($css));
        $this->assertStringNotContainsString('.secondary-button:hover', $this->outsideHoverMedia($css));
    }

    public function test_coarse_pointers_get_forty_four_pixel_controls(): void
    {
        $css = File::get(resource_path('css/app.css'));

        $this->assertMatchesRegularExpression(
            '/@media \(pointer: coarse\)\s*\{(?<block>.*?)\n\}/s',
            $css,
        );
        preg_match('/@media \(pointer: coarse\)\s*\{(?<block>.*?)\n\}/s', $css, $matches);
        $block = $matches['block'] ?? '';

        $this->assertStringContainsString('44px', $block);
        foreach (['button', 'select', 'input', '.primary-button', '.secondary-button', '.nav-link', '.tab'] as $selector) {
            $this->assertStringContainsString($selector, $block, $selector.' is not sized for coarse pointers.');
        }
    }

    public function test_prefers_contrast_and_reduced_transparency_are_honoured(): void
    {
        $css = File::get(resource_path('css/app.css'));

        $this->assertStringContainsString('prefers-contrast: more', $css);
        $this->assertStringContainsString('prefers-reduced-transparency: reduce', $css);
    }

    private function outsideHoverMedia(string $css): string
    {
        return (string) preg_replace('/@media \(hover: hover\)\s*\{.*?\n\}/s', '', $css);
    }
}
