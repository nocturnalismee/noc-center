<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Services\SystemHealth;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemHealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_login_footer_shows_live_status_with_a_last_check_time(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('All systems operational')
            ->assertSee('Last check')
            ->assertSee('WIB')
            ->assertDontSee('Switch to dark theme');
    }

    public function test_a_degraded_health_check_is_never_reported_as_fully_operational(): void
    {
        $this->app->instance(SystemHealth::class, new class extends SystemHealth
        {
            public function check(): array
            {
                return [
                    'state' => 'critical',
                    'label' => 'Service unavailable',
                    'checked_at' => CarbonImmutable::parse('2027-01-02 09:44:12', 'Asia/Jakarta'),
                ];
            }
        });

        $this->get('/login')
            ->assertOk()
            ->assertSee('Service unavailable')
            ->assertSee('Last check 09:44:12 WIB')
            ->assertDontSee('All systems operational');
    }

    public function test_the_login_title_uses_the_contract_size(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('text-[24px]', false);
    }

    public function test_theme_toggles_use_a_fixed_label_with_pressed_state(): void
    {
        $guest = (string) $this->get('/login')->assertOk()->getContent();

        $this->assertStringContainsString('aria-label="Dark theme"', $guest);
        $this->assertStringContainsString('aria-pressed="false"', $guest);
        $this->assertStringNotContainsString('Switch to dark theme', $guest);

        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('aria-label="Dark theme"', false)
            ->assertSee('aria-pressed="false"', false)
            ->assertDontSee('Switch to dark theme');
    }
}
