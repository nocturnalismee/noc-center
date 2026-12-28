<?php

namespace Tests\Feature\Ui;

use App\Models\Alert;
use App\Models\AuditEvent;
use App\Models\Server;
use App\Models\ServerToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResponsiveTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_alerts_table_has_caption_and_mobile_records(): void
    {
        [$admin, $server] = $this->fleet();
        Alert::query()->create([
            'server_id' => $server->id,
            'rule_key' => 'cpu_high',
            'severity' => 'warning',
            'status' => 'open',
            'active_key' => $server->id.':cpu_high',
            'title' => 'CPU High',
            'message' => 'Threshold crossed',
            'context_json' => [],
            'first_seen_at' => now()->subMinutes(5),
            'last_seen_at' => now(),
            'notification_count' => 0,
        ]);

        $html = $this->actingAs($admin)->get(route('alerts.index'))->assertOk()->getContent();

        $this->assertHasTableSurface($html);
        $this->assertStringContainsString('data-mobile-list', $html);
        $this->assertStringContainsString('mobile-record', $html);
        $this->assertStringContainsString('CPU High', $html);
        $this->assertStringContainsString($server->hostname, $html);
    }

    public function test_activity_table_has_caption_and_mobile_records(): void
    {
        [$admin] = $this->fleet();
        AuditEvent::query()->forceCreate([
            'user_id' => $admin->id,
            'action' => 'server.created',
            'target_type' => 'server',
            'target_id' => 'server-1',
            'ip' => '203.0.113.9',
            'user_agent' => 'PHPUnit',
            'meta_json' => ['server_id' => 'server-1'],
            'created_at' => now(),
        ]);

        $html = $this->actingAs($admin)->get(route('activity.index'))->assertOk()->getContent();

        $this->assertHasTableSurface($html);
        $this->assertStringContainsString('data-mobile-list', $html);
        $this->assertStringContainsString('mobile-record', $html);
        $this->assertStringContainsString('server.created', $html);
        $this->assertStringContainsString('203.0.113.9', $html);
    }

    public function test_users_table_has_caption_mobile_records_and_actions(): void
    {
        [$admin] = $this->fleet();
        $target = User::factory()->create(['name' => 'Target Operator', 'email' => 'target@example.com']);

        $html = $this->actingAs($admin)->get(route('settings.users'))->assertOk()->getContent();

        $this->assertHasTableSurface($html);
        $this->assertStringContainsString('data-mobile-list', $html);
        $this->assertStringContainsString('mobile-record', $html);
        $this->assertStringContainsString($target->name, $html);
        $this->assertStringContainsString($target->email, $html);
        $this->assertStringContainsString('Reset password', $html);
        $this->assertStringContainsString('wire:click="openEdit('.$target->id.')"', $html);
    }

    public function test_tokens_table_has_caption_mobile_records_and_revoke_action(): void
    {
        [$admin, $server] = $this->fleet();
        ServerToken::query()->create([
            'server_id' => $server->id,
            'token_hash' => 'hash-value',
            'token_prefix' => 'noc_abc',
            'label' => 'First token',
            'created_by' => $admin->id,
        ]);

        $html = $this->actingAs($admin)->get(route('servers.tokens', $server))->assertOk()->getContent();

        $this->assertHasTableSurface($html);
        $this->assertStringContainsString('data-mobile-list', $html);
        $this->assertStringContainsString('mobile-record', $html);
        $this->assertStringContainsString('noc_abc', $html);
        $this->assertStringContainsString('First token', $html);
        $this->assertStringContainsString("wire:click=\"startRevoke(", $html);
    }

    public function test_deleted_servers_table_has_caption_mobile_records_and_purge_action(): void
    {
        [$admin] = $this->fleet();
        $server = Server::query()->create([
            'name' => 'deleted-01',
            'hostname' => 'deleted-01.example.test',
            'health' => 'ok',
            'issue_codes' => [],
            'is_active' => true,
            'interval_seconds' => 60,
        ]);
        $server->delete();

        $html = $this->actingAs($admin)->get(route('settings.deleted-servers'))->assertOk()->getContent();

        $this->assertHasTableSurface($html);
        $this->assertStringContainsString('data-mobile-list', $html);
        $this->assertStringContainsString('mobile-record', $html);
        $this->assertStringContainsString('deleted-01', $html);
        $this->assertStringContainsString('Purge now', $html);
    }

    public function test_server_table_keeps_mobile_cards_and_has_a_caption(): void
    {
        [$admin, $server] = $this->fleet();

        $html = $this->actingAs($admin)->get(route('servers.index'))->assertOk()->getContent();

        $this->assertStringContainsString('<caption class="sr-only">Servers</caption>', $html);
        $this->assertStringContainsString('data-mobile-list', $html);
        $this->assertStringContainsString($server->name, $html);
    }

    private function assertHasTableSurface(string $html): void
    {
        $this->assertMatchesRegularExpression('/<table[^>]*>.*?<caption class="sr-only">/s', $html);
        $this->assertStringContainsString('data-table-surface', $html);
        $this->assertStringContainsString('data-table', $html);
    }

    /**
     * @return array{User, Server}
     */
    private function fleet(): array
    {
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Admin User']);
        $server = Server::query()->create([
            'name' => 'web-01',
            'hostname' => 'web-01.example.test',
            'health' => 'ok',
            'issue_codes' => [],
            'is_active' => true,
            'interval_seconds' => 60,
        ]);

        return [$admin, $server];
    }
}
