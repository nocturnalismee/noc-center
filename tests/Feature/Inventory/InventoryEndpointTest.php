<?php

declare(strict_types=1);

namespace Tests\Feature\Inventory;

use App\Jobs\ScanServerInventory;
use App\Models\Server;
use App\Models\ServerInventory;
use App\Services\Tokens\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class InventoryEndpointTest extends TestCase
{
    use RefreshDatabase;

    private const URI = '/api/v1/inventory';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function server(): Server
    {
        return Server::query()->create([
            'name' => 'web-01',
            'hostname' => 'web-01.example.test',
        ]);
    }

    private function token(Server $server): string
    {
        return app(TokenService::class)->issue($server)->plain;
    }

    /**
     * @param  array<string, mixed>  $replace
     * @return array<string, mixed>
     */
    private function payload(array $replace = []): array
    {
        return array_replace([
            'schema' => 1,
            'collected_at' => '2027-01-02T04:00:00Z',
            'system' => [
                'os_id' => 'ubuntu',
                'os_id_like' => 'debian',
                'os_version' => '22.04',
                'os_codename' => 'jammy',
                'os_pretty_name' => 'Ubuntu 22.04.4 LTS',
                'arch' => 'x86_64',
                'package_manager' => 'dpkg',
            ],
            'packages' => [
                [
                    'name' => 'openssl',
                    'version' => '3.0.2-0ubuntu1.16',
                    'arch' => 'amd64',
                    'source_name' => 'openssl',
                    'source_version' => '3.0.2-0ubuntu1.15',
                ],
            ],
        ], $replace);
    }

    private function postRaw(string $token, string $body, string $contentType = 'application/json'): \Illuminate\Testing\TestResponse
    {
        return $this->call(
            'POST',
            self::URI,
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => $contentType,
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$token,
                'CONTENT_LENGTH' => (string) strlen($body),
            ],
            $body,
        );
    }

    public function test_valid_inventory_is_accepted_and_queues_scan_without_store(): void
    {
        $server = $this->server();
        $token = $this->token($server);

        $response = $this->withToken($token)->postJson(self::URI, $this->payload());

        $response->assertStatus(202)
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('status', 'queued')
            ->assertJsonPath('unchanged', false)
            ->assertJsonStructure(['status', 'inventory_id', 'unchanged']);

        $inventory = ServerInventory::query()->sole();
        $response->assertJsonPath('inventory_id', $inventory->id);
        $this->assertSame($server->id, $inventory->server_id);
        $this->assertSame('pending', $inventory->scan_status);
        $this->assertSame(1, $inventory->package_count);
        Queue::assertPushed(ScanServerInventory::class, 1);
    }

    public function test_unchanged_inventory_is_not_rescanned(): void
    {
        $server = $this->server();
        $token = $this->token($server);

        $this->withToken($token)->postJson(self::URI, $this->payload())->assertStatus(202);
        $response = $this->withToken($token)->postJson(self::URI, $this->payload());

        $response->assertStatus(202)
            ->assertJsonPath('status', 'unchanged')
            ->assertJsonPath('unchanged', true);
        $this->assertSame(1, ServerInventory::query()->count());
        Queue::assertPushed(ScanServerInventory::class, 1);
    }

    public function test_missing_and_invalid_tokens_are_rejected_without_body_logging(): void
    {
        $this->postJson(self::URI, $this->payload())
            ->assertStatus(401)
            ->assertJsonPath('error', 'unauthorized')
            ->assertHeader('Cache-Control', 'no-store, private');

        $token = $this->token($this->server());
        $this->withToken(substr($token, 0, -1))
            ->postJson(self::URI, $this->payload())
            ->assertStatus(401)
            ->assertJsonPath('error', 'unauthorized');

        Queue::assertNothingPushed();
    }

    public function test_inactive_server_is_forbidden(): void
    {
        $server = $this->server();
        $server->update(['is_active' => false]);
        $token = $this->token($server);

        $this->withToken($token)
            ->postJson(self::URI, $this->payload())
            ->assertStatus(403)
            ->assertJsonPath('error', 'inactive_server');
    }

    public function test_oversized_body_returns_413(): void
    {
        config()->set('vulnerabilities.inventory.max_bytes', 256);
        $token = $this->token($this->server());
        $body = json_encode($this->payload(), JSON_THROW_ON_ERROR);

        $this->postRaw($token, $body)
            ->assertStatus(413)
            ->assertJsonPath('error', 'payload_too_large')
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_non_json_content_type_returns_415(): void
    {
        $token = $this->token($this->server());

        $this->postRaw($token, json_encode($this->payload(), JSON_THROW_ON_ERROR), 'text/plain')
            ->assertStatus(415)
            ->assertJsonPath('error', 'unsupported_media_type');
    }

    public function test_invalid_json_returns_400(): void
    {
        $token = $this->token($this->server());

        $this->postRaw($token, '{"schema":1,')
            ->assertStatus(400)
            ->assertJsonPath('error', 'invalid_json');
    }

    public function test_invalid_payload_and_too_many_packages_return_422(): void
    {
        config()->set('vulnerabilities.inventory.max_packages', 1);
        $token = $this->token($this->server());

        $this->withToken($token)->postJson(self::URI, $this->payload([
            'system' => ['package_manager' => 'unknown'],
        ]))->assertStatus(422)
            ->assertJsonPath('error', 'unprocessable_entity')
            ->assertJsonStructure(['error', 'errors' => ['system.package_manager']]);

        $this->withToken($token)->postJson(self::URI, $this->payload([
            'packages' => [
                ['name' => 'a', 'version' => '1', 'arch' => 'x', 'source_name' => 'a', 'source_version' => '1'],
                ['name' => 'b', 'version' => '1', 'arch' => 'x', 'source_name' => 'b', 'source_version' => '1'],
            ],
        ]))->assertStatus(422)
            ->assertJsonPath('error', 'unprocessable_entity')
            ->assertJsonStructure(['error', 'errors' => ['packages']]);

        Queue::assertNothingPushed();
    }

    public function test_per_token_rate_limit_returns_429_with_retry_after(): void
    {
        config()->set('vulnerabilities.inventory.per_token_per_minute', 2);
        $server = $this->server();
        $token = $this->token($server);

        $this->withToken($token)->postJson(self::URI, $this->payload([
            'packages' => [['name' => 'a', 'version' => '1', 'arch' => 'x', 'source_name' => 'a', 'source_version' => '1']],
        ]))->assertStatus(202);
        $this->withToken($token)->postJson(self::URI, $this->payload([
            'packages' => [['name' => 'b', 'version' => '2', 'arch' => 'x', 'source_name' => 'b', 'source_version' => '2']],
        ]))->assertStatus(202);
        $this->withToken($token)->postJson(self::URI, $this->payload([
            'packages' => [['name' => 'c', 'version' => '3', 'arch' => 'x', 'source_name' => 'c', 'source_version' => '3']],
        ]))->assertStatus(429)
            ->assertJsonPath('error', 'rate_limited')
            ->assertHeader('Retry-After');
    }

    public function test_valid_content_type_with_parameters_is_accepted(): void
    {
        $token = $this->token($this->server());
        $body = json_encode($this->payload(), JSON_THROW_ON_ERROR);

        $this->postRaw($token, $body, 'application/json; charset=utf-8')
            ->assertStatus(202);
    }
}
