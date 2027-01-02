<?php

namespace Tests\Feature\Ui;

use App\Models\Alert;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PageGrammarTest extends TestCase
{
    use RefreshDatabase;

    public function test_wide_pages_use_the_shared_page_shell_and_header(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $server = $this->server();
        $alert = $this->alert($server);

        $routes = [
            route('activity.index'),
            route('audit-log.index'),
            route('settings.users'),
            route('settings.deleted-servers'),
            route('alerts.index'),
            route('alerts.show', $alert),
            route('servers.index'),
            route('servers.tokens', $server),
        ];

        foreach ($routes as $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('page-shell page-shell--wide', $html, $url);
            $this->assertStringContainsString('page-header__title', $html, $url);
        }
    }

    public function test_document_pages_use_the_document_shell_and_shared_header(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $server = $this->server();

        foreach ([
            route('settings.alerts'),
            route('servers.waiting', $server),
        ] as $url) {
            $html = $this->actingAs($admin)->get($url)->assertOk()->getContent();

            $this->assertStringContainsString('page-shell page-shell--document', $html, $url);
            $this->assertStringContainsString('page-header__title', $html, $url);
        }

        $waiting = $this->actingAs($admin)->get(route('servers.waiting', $server))->assertOk()->getContent();
        $this->assertStringContainsString('wire:poll.5s', $waiting);
    }

    private function server(array $attributes = []): Server
    {
        return Server::query()->create(array_merge([
            'name' => 'server-'.Str::lower(Str::ulid()),
            'hostname' => 'agent.example.test',
            'server_type' => 'Web',
            'alerts_enabled' => true,
            'notes' => null,
            'interval_seconds' => 60,
            'health' => 'unknown',
            'issue_codes' => [],
            'is_active' => true,
            'last_seen_at' => null,
            'stale_after' => null,
            'offline_after' => null,
        ], $attributes));
    }

    private function alert(Server $server): Alert
    {
        return Alert::query()->create([
            'server_id' => $server->getKey(),
            'rule_key' => 'cpu_high',
            'severity' => 'warning',
            'status' => 'open',
            'active_key' => $server->getKey().':cpu_high',
            'title' => 'CPU High',
            'message' => 'Threshold crossed on '.$server->name,
            'context_json' => [],
            'first_seen_at' => now()->subMinutes(10),
            'last_seen_at' => now()->subMinute(),
            'notification_count' => 0,
        ]);
    }
}
