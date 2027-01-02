<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TurnstileLoginTest extends TestCase
{
    use RefreshDatabase;

    private const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.turnstile.site_key' => null,
            'services.turnstile.secret_key' => null,
            'services.turnstile.verify_url' => self::VERIFY_URL,
        ]);
    }

    public function test_turnstile_is_disabled_when_keys_are_absent(): void
    {
        Http::fake();

        $response = $this->get('/login')->assertOk();

        $response->assertDontSee('cf-turnstile', false);
        $response->assertDontSee('challenges.cloudflare.com', false);

        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('challenges.cloudflare.com', $csp);
        $this->assertStringContainsString("frame-src 'none'", $csp);

        $user = User::factory()->create([
            'email' => 'disabled@example.com',
            'password' => 'correct-horse-battery',
        ]);

        $this->post('/login', [
            'email' => 'disabled@example.com',
            'password' => 'correct-horse-battery',
        ])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        Http::assertNothingSent();
    }

    public function test_partial_turnstile_configuration_stays_disabled(): void
    {
        config(['services.turnstile.site_key' => 'site-key-only']);

        $this->get('/login')
            ->assertOk()
            ->assertDontSee('cf-turnstile', false)
            ->assertDontSee('challenges.cloudflare.com', false);
    }

    public function test_enabled_turnstile_renders_the_widget_and_csp_allows_cloudflare(): void
    {
        $this->enableTurnstile();

        $response = $this->get('/login')->assertOk();
        $html = (string) $response->getContent();

        $response->assertSee('class="cf-turnstile"', false);
        $response->assertSee('data-sitekey="test-site-key"', false);
        $response->assertSee('https://challenges.cloudflare.com/turnstile/v0/api.js', false);
        $response->assertDontSee('test-secret-key');

        $nonce = $this->cspNonce($response);
        $csp = (string) $response->headers->get('Content-Security-Policy');

        $this->assertStringContainsString("script-src 'self' 'nonce-{$nonce}' 'unsafe-eval' https://challenges.cloudflare.com", $csp);
        $this->assertStringContainsString("connect-src 'self' https://challenges.cloudflare.com", $csp);
        $this->assertStringContainsString('frame-src https://challenges.cloudflare.com', $csp);
        $this->assertStringNotContainsString("frame-src 'none'", $csp);

        preg_match_all('/<script\b(?<attributes>[^>]*)>/is', $html, $matches, PREG_SET_ORDER);
        $turnstileScript = collect($matches)->first(
            fn (array $match): bool => str_contains($match['attributes'], 'challenges.cloudflare.com/turnstile/v0/api.js')
        );

        $this->assertNotNull($turnstileScript, 'The Turnstile script tag was not rendered.');
        $this->assertStringContainsString('nonce="'.$nonce.'"', $turnstileScript['attributes']);
    }

    public function test_enabled_turnstile_renders_a_nonced_client_error_handler(): void
    {
        $this->enableTurnstile();

        $response = $this->get('/login')->assertOk();
        $html = (string) $response->getContent();
        $nonce = $this->cspNonce($response);

        $response->assertSee('data-error-callback="nocTurnstileError"', false);
        $response->assertSee('data-callback="nocTurnstileSuccess"', false);
        $response->assertSee('id="turnstile-client-error"', false);
        $response->assertSee('role="alert"', false);
        $this->assertStringContainsString('window.nocTurnstileError = function', $html);
        $this->assertStringContainsString('window.nocTurnstileSuccess = function', $html);

        preg_match_all('/<script\b(?<attributes>[^>]*)>(?<body>.*?)<\/script>/is', $html, $matches, PREG_SET_ORDER);
        $callbackScript = collect($matches)->first(
            fn (array $match): bool => str_contains($match['body'], 'window.nocTurnstileError')
        );

        $this->assertNotNull($callbackScript, 'The Turnstile callback script was not rendered.');
        $this->assertStringContainsString('nonce="'.$nonce.'"', $callbackScript['attributes']);
    }

    public function test_a_missing_turnstile_token_is_rejected_before_calling_cloudflare(): void
    {
        $this->enableTurnstile();
        Http::fake();

        User::factory()->create([
            'email' => 'missing-token@example.com',
            'password' => 'correct-horse-battery',
        ]);

        $response = $this->from('/login')->post('/login', [
            'email' => 'missing-token@example.com',
            'password' => 'correct-horse-battery',
        ]);

        $response->assertRedirect('/login');
        $this->assertGuest();
        Http::assertNothingSent();

        // Render the redirect target so the flashed error and focus state are
        // verified as the user sees them (asserting the session first would
        // consume the flash in the test client and hide this regression).
        $this->get('/login')
            ->assertOk()
            ->assertSee('data-error-summary', false)
            ->assertSee('role="alert"', false)
            ->assertSee('id="turnstile-error"', false)
            ->assertSee('Verification failed. Complete the security check and try again.')
            ->assertSee('value="missing-token@example.com"', false);
    }

    public function test_a_rejected_turnstile_token_keeps_the_user_guest_and_sends_the_verification_payload(): void
    {
        $this->enableTurnstile();
        Http::fake([
            self::VERIFY_URL => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']]),
        ]);

        User::factory()->create([
            'email' => 'rejected@example.com',
            'password' => 'correct-horse-battery',
        ]);

        $response = $this->from('/login')->post('/login', [
            'email' => 'rejected@example.com',
            'password' => 'correct-horse-battery',
            'cf-turnstile-response' => 'bad-token',
        ]);

        $response->assertRedirect('/login');
        $response->assertSessionHasErrors([
            'cf-turnstile-response' => 'Verification failed. Complete the security check and try again.',
        ]);
        $this->assertGuest();

        Http::assertSent(fn ($request): bool => $request->url() === self::VERIFY_URL
            && $request->method() === 'POST'
            && $request['secret'] === 'test-secret-key'
            && $request['response'] === 'bad-token'
            && $request['remoteip'] === '127.0.0.1');
    }

    public function test_cloudflare_http_failure_fails_closed(): void
    {
        $this->enableTurnstile();
        Http::fake([
            self::VERIFY_URL => Http::response(['success' => true], 500),
        ]);

        User::factory()->create([
            'email' => 'server-error@example.com',
            'password' => 'correct-horse-battery',
        ]);

        $this->from('/login')->post('/login', [
            'email' => 'server-error@example.com',
            'password' => 'correct-horse-battery',
            'cf-turnstile-response' => 'token',
        ])->assertRedirect('/login')->assertSessionHasErrors('cf-turnstile-response');

        $this->assertGuest();
    }

    public function test_cloudflare_connection_failure_fails_closed(): void
    {
        $this->enableTurnstile();
        Http::fake(function () {
            throw new ConnectionException('Connection timed out.');
        });

        User::factory()->create([
            'email' => 'offline@example.com',
            'password' => 'correct-horse-battery',
        ]);

        $this->from('/login')->post('/login', [
            'email' => 'offline@example.com',
            'password' => 'correct-horse-battery',
            'cf-turnstile-response' => 'token',
        ])->assertRedirect('/login')->assertSessionHasErrors('cf-turnstile-response');

        $this->assertGuest();
    }

    public function test_a_verified_turnstile_token_allows_login(): void
    {
        $this->enableTurnstile();
        Http::fake([
            self::VERIFY_URL => Http::response(['success' => true, 'hostname' => 'localhost']),
        ]);

        $user = User::factory()->create([
            'email' => 'verified@example.com',
            'password' => 'correct-horse-battery',
        ]);

        $response = $this->post('/login', [
            'email' => 'verified@example.com',
            'password' => 'correct-horse-battery',
            'cf-turnstile-response' => 'good-token',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);

        Http::assertSent(fn ($request): bool => $request->url() === self::VERIFY_URL
            && $request['secret'] === 'test-secret-key'
            && $request['response'] === 'good-token'
            && $request['remoteip'] === '127.0.0.1');
    }

    private function enableTurnstile(): void
    {
        config([
            'services.turnstile.site_key' => 'test-site-key',
            'services.turnstile.secret_key' => 'test-secret-key',
        ]);
    }

    private function cspNonce($response): string
    {
        $csp = (string) $response->headers->get('Content-Security-Policy');
        preg_match("/'nonce-([A-Za-z0-9+\/=_-]+)'/", $csp, $matches);

        return $matches[1];
    }
}
