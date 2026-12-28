<?php

namespace Tests\Feature\Ui;

use App\Livewire\Servers\Waiting;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class WaitingPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_waiting_page_renders_realtime_hook_and_keeps_the_five_second_fallback(): void
    {
        config(['noc.realtime.enabled' => true, 'noc.realtime.debounce_ms' => 500]);

        $admin = User::factory()->create(['role' => 'admin']);
        $server = $this->server();

        $this->actingAs($admin)
            ->get(route('servers.waiting', $server))
            ->assertOk()
            ->assertSee('data-realtime="waiting"', false)
            ->assertSee("channel: 'server.{$server->getKey()}'", false)
            ->assertSee("event: 'SampleStored'", false)
            ->assertSee('method: \'poll\'', false)
            ->assertSee('wire:poll.5s', false);
    }

    public function test_the_waiting_page_only_polls_when_realtime_is_disabled(): void
    {
        config(['noc.realtime.enabled' => false]);

        $admin = User::factory()->create(['role' => 'admin']);
        $server = $this->server();

        $this->actingAs($admin)
            ->get(route('servers.waiting', $server))
            ->assertOk()
            ->assertDontSee('data-realtime', false)
            ->assertDontSee('SampleStored', false)
            ->assertSee('wire:poll.5s', false);
    }

    public function test_the_waiting_indicator_only_renders_while_waiting(): void
    {
        Carbon::setTestNow('2026-01-01 00:00:00');
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);

        $server = $this->server();

        $waiting = Livewire::test(Waiting::class, ['server' => $server])
            ->assertSeeHtml('data-waiting-indicator')
            ->assertSee('is-breathing');

        Carbon::setTestNow('2026-01-01 00:10:01');

        $waiting->call('poll')
            ->assertSee('No sample after 10 minutes')
            ->assertSee('data-copy-label', false)
            ->assertSee('data-copy-target="agent-status-command"', false)
            ->assertDontSeeHtml('data-waiting-indicator');

        $connectedServer = $this->server('web-02');
        $connectedServer->forceFill(['last_seen_at' => now()])->save();

        Livewire::test(Waiting::class, ['server' => $connectedServer])
            ->assertSee('Agent connected')
            ->assertDontSeeHtml('data-waiting-indicator');

        Carbon::setTestNow();
    }

    private function server(string $name = 'web-01'): Server
    {
        return Server::query()->create([
            'name' => $name,
            'hostname' => $name.'.nusantara.id',
            'server_type' => 'Web',
            'alerts_enabled' => true,
            'notes' => null,
            'interval_seconds' => 60,
        ]);
    }
}
