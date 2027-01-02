<?php

namespace Tests\Feature\Ui;

use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ServerStatusTest extends TestCase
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

    public function test_guests_are_redirected_from_the_status_endpoint(): void
    {
        $server = $this->server();

        $this->get(route('servers.status', $server))->assertRedirect('/login');
    }

    public function test_a_viewer_can_read_the_minimal_sample_status_without_token_material(): void
    {
        $viewer = User::factory()->create();
        $server = $this->server();

        $response = $this->actingAs($viewer)
            ->getJson(route('servers.status', $server))
            ->assertOk()
            ->assertExactJson(['has_sample' => false, 'last_sample_at' => null])
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->assertStringNotContainsString('token', strtolower((string) $response->getContent()));
    }

    public function test_the_status_endpoint_reports_the_first_sample(): void
    {
        $viewer = User::factory()->create();
        $server = $this->server([
            'last_seen_at' => now(),
            'last_sample_at' => now(),
            'stale_after' => now()->addMinutes(3),
            'offline_after' => now()->addMinutes(5),
        ]);

        $this->actingAs($viewer)
            ->getJson(route('servers.status', $server))
            ->assertOk()
            ->assertJsonPath('has_sample', true)
            ->assertJsonPath('last_sample_at', now()->utc()->toIso8601String())
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function server(array $attributes = []): Server
    {
        return Server::query()->create(array_merge([
            'name' => 'web-01',
            'hostname' => 'web-01.example.test',
            'health' => 'unknown',
            'issue_codes' => [],
            'is_active' => true,
            'interval_seconds' => 60,
        ], $attributes));
    }
}
