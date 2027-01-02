<?php

namespace Tests\Feature\Ui;

use App\Livewire\Activity\Index;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

class ActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_viewers_are_forbidden_and_operators_can_read(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin User']);
        $operator = User::factory()->create(['role' => 'operator']);
        $viewer = User::factory()->create();

        $this->event('server.created', $admin, ['server_id' => '01HZZZ'], '2026-11-21 09:00:00');

        $this->get('/activity')->assertRedirect('/login');
        $this->actingAs($viewer)->get('/activity')->assertForbidden();

        $this->actingAs($operator)
            ->get('/activity')
            ->assertOk()
            ->assertSee('Activity')
            ->assertSee('server.created')
            ->assertSee('Admin User')
            ->assertSee('server_id=01HZZZ')
            ->assertSee(route('audit-log.index'), false);

        $this->actingAs($admin)
            ->get('/activity')
            ->assertOk()
            ->assertSee('server.created');
    }

    public function test_activity_is_a_short_recent_feed_without_audit_filters(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin User']);

        for ($i = 1; $i <= 55; $i++) {
            $this->event(
                sprintf('event.%02d', $i),
                $admin,
                ['sequence' => $i],
                Carbon::parse('2026-11-21 09:00:00', 'UTC')->addMinutes($i)->toDateTimeString(),
            );
        }

        $this->actingAs($admin);

        $component = Livewire::test(Index::class)
            ->assertViewHas('events', fn ($events): bool => $events->count() === 50 && $events->first()->action === 'event.55')
            ->assertDontSee('id="activity-action"', false)
            ->assertDontSee('Clear filters');

        $html = $component->html();
        $this->assertStringContainsString('event.55', $html);
        $this->assertStringNotContainsString('event.01', $html);
    }

    public function test_activity_shows_metadata_values_and_redacts_secrets(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->event('settings.updated', $admin, [
            'key' => 'alerts.channels.telegram.bot_token',
            'token' => 'secret-value',
            'note' => str_repeat('b', 80),
        ], '2026-11-21 09:00:00');

        $html = $this->actingAs($admin)
            ->get('/activity')
            ->assertOk()
            ->assertSee('key=alerts.channels.telegram.bot_token')
            ->assertSee('token=[redacted]')
            ->assertDontSee('secret-value')
            ->getContent();

        $this->assertStringNotContainsString(str_repeat('b', 80), $html);
        $this->assertStringContainsString(str_repeat('b', 40), $html);
    }

    public function test_the_activity_page_is_read_only_and_has_no_mutation_routes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->event('server.created', $admin, [], '2026-11-21 09:00:00');

        $this->assertFalse(Route::has('activity.update'));
        $this->assertFalse(Route::has('activity.delete'));
        $this->assertFalse(Route::has('activity.destroy'));

        $this->actingAs($admin);

        $this->delete('/activity')->assertStatus(405);
        $this->put('/activity')->assertStatus(405);

        $this->get('/activity')
            ->assertOk()
            ->assertDontSee('Delete')
            ->assertDontSee('Edit');
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function event(string $action, User $actor, array $meta, string $createdAt): AuditEvent
    {
        return AuditEvent::query()->forceCreate([
            'user_id' => $actor->id,
            'action' => $action,
            'target_type' => null,
            'target_id' => null,
            'ip' => '203.0.113.5',
            'user_agent' => 'PHPUnit',
            'meta_json' => $meta === [] ? null : $meta,
            'created_at' => Carbon::parse($createdAt, 'UTC'),
        ]);
    }
}
