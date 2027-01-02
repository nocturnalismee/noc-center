<?php

namespace Tests\Feature\Ui;

use App\Livewire\Servers\Create;
use App\Livewire\Servers\Waiting;
use App\Models\AuditEvent;
use App\Models\Server;
use App\Models\ServerToken;
use App\Models\User;
use App\Services\Servers\ServerService;
use App\Services\Tokens\TokenService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PDOException;
use RuntimeException;
use Tests\TestCase;

class CreateServerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-23 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_guests_are_redirected_to_the_sign_in_screen(): void
    {
        $server = $this->server();

        $this->get('/servers/create')->assertRedirect('/login');
        $this->get(route('servers.token-reveal', $server))->assertRedirect('/login');
        $this->get(route('servers.waiting', $server))->assertRedirect('/login');
    }

    public function test_a_viewer_cannot_open_the_wizard_reveal_or_waiting_page(): void
    {
        $viewer = User::factory()->create();
        $server = $this->server();

        $this->actingAs($viewer)->get('/servers/create')->assertForbidden();
        $this->actingAs($viewer)->get(route('servers.token-reveal', $server))->assertForbidden();
        $this->actingAs($viewer)->get(route('servers.waiting', $server))->assertForbidden();
    }

    public function test_operators_and_admins_can_open_the_wizard(): void
    {
        foreach (['operator', 'admin'] as $role) {
            $user = User::factory()->create(['role' => $role]);

            $this->actingAs($user)
                ->get('/servers/create')
                ->assertOk()
                ->assertSee('Add server')
                ->assertSee('Details')
                ->assertSee('Review')
                ->assertSee(route('agent.guide'), false)
                ->assertSee(route('servers.index'), false)
                ->assertSee('Install');
        }
    }

    public function test_server_forms_use_shared_sections_progress_and_sticky_actions(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)
            ->get('/servers/create')
            ->assertOk()
            ->assertSee('page-shell', false)
            ->assertSee('page-header', false)
            ->assertSee('form-section', false)
            ->assertSee('data-sticky-actions', false)
            ->assertSee('data-step-state="current"', false)
            ->assertSee('data-step-state="upcoming"', false)
            ->assertSee('aria-current="step"', false);

        Livewire::test(Create::class)
            ->set('name', 'web-03')
            ->set('hostname', 'web-03.nusantara.id')
            ->call('goToReview')
            ->assertSee('data-step-state="completed"', false)
            ->assertSee('data-step-state="current"', false);

        $this->actingAs($operator)
            ->get(route('servers.edit', $this->server()))
            ->assertOk()
            ->assertSee('page-shell', false)
            ->assertSee('page-header', false)
            ->assertSee('form-section', false)
            ->assertSee('data-sticky-actions', false);
    }

    public function test_the_reveal_checklist_uses_local_checkboxes_for_each_step(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $server = $this->server();

        $html = $this->actingAs($operator)
            ->withSession(['issued_token' => $this->payload($server)])
            ->get(route('servers.token-reveal', $server))
            ->assertOk()
            ->assertSee('Token copied')
            ->assertSee('Install the agent')
            ->assertSee('Wait for the first sample')
            ->getContent();

        $this->assertSame(3, preg_match_all('/<input\b[^>]*data-install-check[^>]*>/', $html));
        $this->assertStringNotContainsString('wire:model', $html);
    }

    public function test_the_reveal_has_one_primary_action_a_standard_header_and_a_polling_checklist(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $server = $this->server();
        $payload = $this->payload($server);

        $html = $this->actingAs($operator)
            ->withSession(['issued_token' => $payload])
            ->get(route('servers.token-reveal', $server))
            ->assertOk()
            ->assertSee('page-header__title', false)
            ->assertSee('min-h-14', false)
            ->assertSee('data-install-key="'.$server->getKey().'-'.$payload['prefix'].'"', false)
            ->assertSee('data-install-poll-url="'.route('servers.status', $server).'"', false)
            ->assertSee('data-install-status', false)
            ->assertSee('data-install-step="0"', false)
            ->getContent();

        $this->assertSame(1, preg_match_all('/class="primary-button"/', $html), 'Token reveal must have one primary action.');
        $this->assertStringNotContainsString('>View server</a>', $html);
        $this->assertStringContainsString('href="'.route('servers.tokens', $server).'"', $html);
    }

    public function test_the_operator_can_open_the_reveal_and_waiting_pages(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $server = $this->server();

        $this->actingAs($operator)
            ->withSession(['issued_token' => $this->payload($server)])
            ->get(route('servers.token-reveal', $server))
            ->assertOk();

        $this->actingAs($operator)
            ->get(route('servers.waiting', $server))
            ->assertOk()
            ->assertSee('Waiting for first check-in');
    }

    public function test_step_one_requires_name_and_hostname_and_stays_on_step_one(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']));

        Livewire::test(Create::class)
            ->call('goToReview')
            ->assertHasErrors(['name' => 'required', 'hostname' => 'required'])
            ->assertSet('step', 1)
            ->assertSee('Details');
    }

    public function test_step_one_enforces_interval_and_notes_bounds(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']));

        Livewire::test(Create::class)
            ->set('name', 'web-03')
            ->set('hostname', 'web-03.nusantara.id')
            ->set('interval_seconds', '9')
            ->set('notes', str_repeat('a', 2001))
            ->call('goToReview')
            ->assertHasErrors([
                'interval_seconds' => 'between',
                'notes' => 'max',
            ])
            ->assertSet('step', 1);
    }

    public function test_step_one_rejects_a_duplicate_name_without_a_server_error(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']));
        $this->server(['name' => 'web-03']);

        Livewire::test(Create::class)
            ->set('name', 'web-03')
            ->set('hostname', 'other.nusantara.id')
            ->call('goToReview')
            ->assertHasErrors(['name' => 'unique'])
            ->assertSet('step', 1);
    }

    public function test_step_two_shows_a_review_and_back_keeps_the_values(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']));

        Livewire::test(Create::class)
            ->set('name', 'web-03')
            ->set('hostname', 'web-03.nusantara.id')
            ->set('server_type', 'Web')
            ->set('interval_seconds', '120')
            ->set('provider', 'Nusantara Cloud')
            ->set('location', 'Jakarta')
            ->set('ip_address', '203.0.113.10')
            ->set('label', 'asset-042')
            ->set('notes', 'Primary Laravel application server')
            ->call('goToReview')
            ->assertSet('step', 2)
            ->assertSee('Review')
            ->assertSee('web-03')
            ->assertSee('web-03.nusantara.id')
            ->assertSee('Web')
            ->assertSee('Nusantara Cloud')
            ->assertSee('Jakarta')
            ->assertSee('203.0.113.10')
            ->assertSee('asset-042')
            ->assertSee('Primary Laravel application server')
            ->call('back')
            ->assertSet('step', 1)
            ->assertSet('name', 'web-03')
            ->assertSet('interval_seconds', '120')
            ->assertSet('provider', 'Nusantara Cloud')
            ->assertSet('location', 'Jakarta')
            ->assertSet('ip_address', '203.0.113.10')
            ->assertSet('label', 'asset-042');
    }

    public function test_step_one_validates_optional_asset_metadata(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']));

        Livewire::test(Create::class)
            ->set('name', 'web-03')
            ->set('hostname', 'web-03.nusantara.id')
            ->set('provider', str_repeat('a', 101))
            ->set('location', str_repeat('a', 101))
            ->set('ip_address', 'not-an-ip')
            ->set('label', str_repeat('a', 101))
            ->call('goToReview')
            ->assertHasErrors([
                'provider' => 'max',
                'location' => 'max',
                'ip_address' => 'ip',
                'label' => 'max',
            ])
            ->assertSet('step', 1);
    }

    public function test_an_invalid_review_submit_returns_to_step_one_with_errors(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']));

        $component = Livewire::test(Create::class)
            ->set('name', 'web-03')
            ->set('hostname', 'web-03.nusantara.id')
            ->call('goToReview')
            ->assertSet('step', 2);

        // A competing row can appear between review and submit.
        $this->server(['name' => 'web-03']);

        $component
            ->call('create')
            ->assertSet('step', 1)
            ->assertHasErrors(['name' => 'unique']);

        $this->assertSame(1, Server::query()->count());
        $this->assertSame(0, ServerToken::query()->count());
    }

    public function test_a_unique_race_inside_the_service_surfaces_as_a_form_error(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']));

        $previous = new PDOException('UNIQUE constraint failed: servers.name', 23000);
        $previous->errorInfo = ['23000', 19, 'UNIQUE constraint failed: servers.name'];

        $this->mock(ServerService::class, function ($mock) use ($previous): void {
            $mock->shouldReceive('create')->once()->andThrow(
                new QueryException('sqlite', 'insert into "servers" ("name") values (?)', ['web-03'], $previous),
            );
        });

        Livewire::test(Create::class)
            ->set('name', 'web-03')
            ->set('hostname', 'web-03.nusantara.id')
            ->call('goToReview')
            ->call('create')
            ->assertSet('step', 1)
            ->assertHasErrors(['name']);

        $this->assertSame(0, Server::query()->count());
        $this->assertSame(0, ServerToken::query()->count());
    }

    public function test_a_token_failure_rolls_back_the_server_and_audits(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']));

        $this->mock(TokenService::class, function ($mock): void {
            $mock->shouldReceive('issue')->andThrow(new RuntimeException('token failure'));
        });

        try {
            Livewire::test(Create::class)
                ->set('name', 'web-03')
                ->set('hostname', 'web-03.nusantara.id')
                ->call('goToReview')
                ->call('create');

            $this->fail('Expected the token failure to propagate.');
        } catch (RuntimeException $exception) {
            $this->assertSame('token failure', $exception->getMessage());
        }

        $this->assertSame(0, Server::query()->count());
        $this->assertSame(0, ServerToken::query()->count());
        $this->assertSame(0, AuditEvent::query()->count());
    }

    public function test_a_successful_submit_creates_the_server_and_token_and_redirects(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $this->actingAs($operator);

        $component = Livewire::test(Create::class)
            ->set('name', 'web-03')
            ->set('hostname', 'web-03.nusantara.id')
            ->set('server_type', 'Web')
            ->set('interval_seconds', '120')
            ->set('provider', 'Nusantara Cloud')
            ->set('location', 'Jakarta')
            ->set('ip_address', '203.0.113.10')
            ->set('label', 'asset-042')
            ->set('notes', 'Primary Laravel application server')
            ->call('goToReview')
            ->call('create')
            ->assertHasNoErrors();

        $server = Server::query()->where('name', 'web-03')->firstOrFail();

        $component->assertRedirect(route('servers.token-reveal', $server));

        $this->assertSame('web-03.nusantara.id', $server->hostname);
        $this->assertSame('Web', $server->server_type);
        $this->assertSame(120, $server->interval_seconds);
        $this->assertSame('Nusantara Cloud', $server->provider);
        $this->assertSame('Jakarta', $server->location);
        $this->assertSame('203.0.113.10', $server->ip_address);
        $this->assertSame('asset-042', $server->label);
        $this->assertSame('Primary Laravel application server', $server->notes);
        $this->assertTrue($server->alerts_enabled);

        $this->assertSame(1, ServerToken::query()->count());

        $payload = session('issued_token');

        $this->assertIsArray($payload);
        $this->assertSame(['server_id', 'token_cipher', 'prefix'], array_keys($payload));
        $this->assertSame($server->getKey(), $payload['server_id']);

        $plain = Crypt::decryptString($payload['token_cipher']);
        $this->assertSame('noc_', substr($plain, 0, 4));
        $this->assertSame(substr($plain, 0, 8), $payload['prefix']);
        $this->assertStringNotContainsString($plain, (string) json_encode($payload));

        $component->assertDontSee($plain);

        // The flashed payload survives the redirect and is revealed once.
        $this->actingAs($operator)
            ->get(route('servers.token-reveal', $server))
            ->assertOk()
            ->assertSee($plain);

        $this->actingAs($operator)
            ->get(route('servers.token-reveal', $server))
            ->assertNotFound();

        $stored = json_encode(DB::table('server_tokens')->get())
            .json_encode(DB::table('audit_events')->get());

        $this->assertStringNotContainsString($plain, (string) $stored);

        $token = ServerToken::query()->firstOrFail();

        $this->assertNotSame($plain, $token->token_hash);
        $this->assertSame($payload['prefix'], $token->token_prefix);
        $this->assertSame($operator->getKey(), $token->created_by);
    }

    public function test_the_wizard_never_renders_a_token_before_the_reveal(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']));

        Livewire::test(Create::class)
            ->set('name', 'web-03')
            ->set('hostname', 'web-03.nusantara.id')
            ->call('goToReview')
            ->assertDontSee('noc_')
            ->assertDontSee('issued_token');
    }

    public function test_the_reveal_page_shows_the_token_once_with_details_and_no_store(): void
    {
        config(['app.url' => 'httpS://panel.example.com/']);

        $operator = User::factory()->create(['role' => 'operator']);
        $server = $this->server();
        $payload = $this->payload($server);
        $plain = Crypt::decryptString($payload['token_cipher']);

        $response = $this->actingAs($operator)
            ->withSession(['issued_token' => $payload])
            ->get(route('servers.token-reveal', $server));

        $response->assertOk()
            ->assertSee('Server created')
            ->assertSee($server->name)
            ->assertSee($server->hostname)
            ->assertSee($plain)
            ->assertSee($payload['prefix'])
            ->assertSee('Copy this token now. It will not be shown again.')
            ->assertSee('agent/install.sh')
            ->assertSee('--api-url https://panel.example.com/api/v1/ingest')
            ->assertSee('--token-file /root/noc-token')
            ->assertSee('sudo curl -fsSL https://panel.example.com/agent/download -o /root/noc-agent.tar.gz')
            ->assertSee('sudo rm -rf /root/noc-agent')
            ->assertSee('sudo tar -xzpf /root/noc-agent.tar.gz -C /root')
            ->assertSee('sudo /root/noc-agent/install.sh')
            ->assertDontSee('/tmp/noc-agent/install.sh')
            ->assertDontSee('httpS://')
            ->assertSee(route('servers.waiting', $server), false)
            ->assertSee('Never')
            ->assertSee('24 hours')
            ->assertSee('HMAC-SHA256')
            ->assertHeaderContains('Cache-Control', 'no-store');

        $this->assertStringNotContainsString($plain, (string) $response->viewData('installCommand'));

        $this->actingAs($operator)
            ->get(route('servers.token-reveal', $server))
            ->assertNotFound()
            ->assertDontSee($plain);
    }

    public function test_the_reveal_page_returns_404_for_a_missing_malformed_or_mismatched_payload(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $server = $this->server();
        $other = $this->server(['name' => 'db-01', 'hostname' => 'db-01.nusantara.id']);

        $this->actingAs($operator)
            ->withSession(['issued_token' => ['server_id' => $other->getKey(), 'token_cipher' => Crypt::encryptString($this->plain()), 'prefix' => 'noc_abc']])
            ->get(route('servers.token-reveal', $server))
            ->assertNotFound();

        $this->actingAs($operator)
            ->withSession(['issued_token' => ['server_id' => $server->getKey(), 'token_cipher' => Crypt::encryptString('not-a-token'), 'prefix' => 'noc_abc']])
            ->get(route('servers.token-reveal', $server))
            ->assertNotFound();

        $this->actingAs($operator)
            ->withSession(['issued_token' => ['server_id' => $server->getKey(), 'token_cipher' => 'not-ciphertext', 'prefix' => 'noc_abc']])
            ->get(route('servers.token-reveal', $server))
            ->assertNotFound();

        $this->actingAs($operator)
            ->withSession(['issued_token' => ['server_id' => $server->getKey()]])
            ->get(route('servers.token-reveal', $server))
            ->assertNotFound();

        $this->actingAs($operator)
            ->withSession(['issued_token' => ['server_id' => $server->getKey(), 'token_cipher' => Crypt::encryptString($this->plain()), 'prefix' => 'noc_nope']])
            ->get(route('servers.token-reveal', $server))
            ->assertNotFound();
    }

    public function test_the_waiting_page_polls_until_the_server_is_seen_then_stops(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $server = $this->server();

        $this->actingAs($operator);

        $component = Livewire::test(Waiting::class, ['server' => $server])
            ->assertSee('Waiting for first check-in')
            ->assertSeeHtml('wire:poll.5s.visible="poll"');

        Carbon::setTestNow('2026-11-23 12:04:59');
        $component->call('poll')
            ->assertSee('Waiting for first check-in')
            ->assertSeeHtml('wire:poll.5s.visible="poll"');

        $server->forceFill(['last_seen_at' => now()])->save();

        $component->call('poll')
            ->assertSee('Agent connected')
            ->assertSee(route('servers.show', $server), false)
            ->assertDontSeeHtml('wire:poll.5s.visible="poll"');
    }

    public function test_the_waiting_page_stops_polling_after_ten_minutes(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']));
        $server = $this->server();

        $component = Livewire::test(Waiting::class, ['server' => $server]);

        Carbon::setTestNow('2026-11-23 12:10:00');

        $component->call('poll')
            ->assertSee('Troubleshooting')
            ->assertSee('systemctl status noc-agent.timer')
            ->assertSee('journalctl -u noc-agent -n 50')
            ->assertDontSeeHtml('wire:poll.5s.visible="poll"')
            ->assertDontSee('Agent connected');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function server(array $attributes = []): Server
    {
        return Server::query()->create([
            'name' => $attributes['name'] ?? 'web-01',
            'hostname' => $attributes['hostname'] ?? 'web-01.nusantara.id',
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
        ]);
    }

    /**
     * @return array{server_id: string, token_cipher: string, prefix: string}
     */
    private function payload(Server $server): array
    {
        $plain = $this->plain();

        return [
            'server_id' => $server->getKey(),
            'token_cipher' => Crypt::encryptString($plain),
            'prefix' => substr($plain, 0, 8),
        ];
    }

    private function plain(): string
    {
        return 'noc_'.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }
}
