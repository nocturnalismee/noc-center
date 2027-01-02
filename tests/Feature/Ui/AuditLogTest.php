<?php

namespace Tests\Feature\Ui;

use App\Livewire\AuditLog\Index;
use App\Models\AuditEvent;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_viewers_are_forbidden_and_operators_can_read(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin User']);
        $operator = User::factory()->create(['role' => 'operator']);
        $viewer = User::factory()->create();

        $this->event('server.created', $admin, ['server_id' => '01HZZZ'], '2026-11-21 09:00:00');

        $this->get('/audit-log')->assertRedirect('/login');
        $this->actingAs($viewer)->get('/audit-log')->assertForbidden();

        $this->actingAs($operator)
            ->get('/audit-log')
            ->assertOk()
            ->assertSee('Audit log')
            ->assertSee('server.created')
            ->assertSee('Admin User')
            ->assertSee('server_id=01HZZZ');

        $this->actingAs($admin)
            ->get('/audit-log')
            ->assertOk()
            ->assertSee('server.created');
    }

    public function test_activity_filters_by_action_actor_and_date(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin User']);
        $operator = User::factory()->create(['role' => 'operator', 'name' => 'Operator User']);

        $this->event('server.created', $admin, ['server_id' => '01AAA'], '2026-11-20 09:00:00');
        $this->event('user.role_changed', $operator, ['user_id' => 9], '2026-11-21 10:00:00');
        $this->event('token.revoked', $admin, ['token_id' => 10], '2026-11-22 11:00:00');

        $this->actingAs($admin);

        Livewire::test(Index::class)
            ->set('action', 'server.created')
            ->assertSee('server_id=01AAA')
            ->assertDontSee('user_id')
            ->assertDontSee('token_id');

        Livewire::test(Index::class)
            ->set('actorId', (string) $operator->id)
            ->assertSee('user_id=9')
            ->assertDontSee('server_id')
            ->assertDontSee('token_id');

        Livewire::test(Index::class)
            ->set('from', '2026-11-22')
            ->set('to', '2026-11-22')
            ->assertSee('token_id=10')
            ->assertDontSee('server_id')
            ->assertDontSee('user_id');
    }

    public function test_audit_targets_are_labeled_without_php_namespaces_and_times_are_wib(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $server = Server::query()->create([
            'name' => 'web-01',
            'hostname' => 'web-01.nusantara.id',
            'interval_seconds' => 60,
            'health' => 'unknown',
            'issue_codes' => [],
            'is_active' => true,
        ]);

        $this->event('server.updated', $admin, ['server_id' => $server->id], '2026-11-22 08:30:00', Server::class, $server->id);

        $this->actingAs($admin)
            ->get('/audit-log')
            ->assertOk()
            ->assertSee('Server · web-01')
            ->assertDontSee('App\\Models\\Server')
            ->assertSee('WIB');
    }

    public function test_audit_metadata_contains_visible_values_and_redacts_secrets(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->event('settings.updated', $admin, [
            'key' => 'alerts.channels.telegram.bot_token',
            'is_secret' => true,
            'token' => 'secret-token-value',
            'note' => str_repeat('a', 80),
            'nested' => ['a' => 1],
        ], '2026-11-22 08:30:00');

        $html = $this->actingAs($admin)
            ->get('/audit-log')
            ->assertOk()
            ->assertSee('is_secret=true')
            ->assertSee('token=[redacted]')
            ->assertSee('nested=[structured]')
            ->assertDontSee('secret-token-value')
            ->getContent();

        $this->assertStringNotContainsString(str_repeat('a', 80), $html);
        $this->assertStringContainsString(str_repeat('a', 40), $html);
    }

    public function test_audit_date_filters_use_jakarta_calendar_days(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin User']);

        // 2026-11-22 00:30 in Asia/Jakarta, still 2026-11-21 in UTC.
        $this->event('server.created', $admin, ['server_id' => '01JKT1'], '2026-11-21 17:30:00');
        // 2026-11-21 23:30 in Asia/Jakarta, also 2026-11-21 in UTC.
        $this->event('token.revoked', $admin, ['token_id' => 11], '2026-11-21 16:30:00');

        $this->actingAs($admin);

        Livewire::test(Index::class)
            ->set('from', '2026-11-22')
            ->set('to', '2026-11-22')
            ->assertSee('server_id=01JKT1')
            ->assertDontSee('token_id=11');
    }

    public function test_the_audit_page_is_read_only_and_has_no_mutation_routes(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->event('server.created', $admin, [], '2026-11-21 09:00:00');

        $this->assertFalse(Route::has('audit-log.update'));
        $this->assertFalse(Route::has('audit-log.delete'));
        $this->assertFalse(Route::has('audit-log.destroy'));

        $this->actingAs($admin);

        $this->delete('/audit-log')->assertStatus(405);
        $this->put('/audit-log')->assertStatus(405);

        $this->get('/audit-log')
            ->assertOk()
            ->assertDontSee('Delete')
            ->assertDontSee('Edit');
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function event(
        string $action,
        User $actor,
        array $meta,
        string $createdAt,
        ?string $targetType = null,
        ?string $targetId = null,
    ): AuditEvent {
        return AuditEvent::query()->forceCreate([
            'user_id' => $actor->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'ip' => '203.0.113.5',
            'user_agent' => 'PHPUnit',
            'meta_json' => $meta === [] ? null : $meta,
            'created_at' => Carbon::parse($createdAt, 'UTC'),
        ]);
    }
}
