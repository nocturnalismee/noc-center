<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class Turnstile
{
    public const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /**
     * Turnstile is active only when both the public site key and the secret
     * key are configured. A half-configured environment stays disabled rather
     * than blocking sign-in.
     */
    public function enabled(): bool
    {
        return $this->siteKey() !== null && $this->secretKey() !== null;
    }

    public function siteKey(): ?string
    {
        return $this->configuredValue('services.turnstile.site_key');
    }

    /**
     * Verify a Turnstile token with Cloudflare. Missing tokens, HTTP failures,
     * malformed responses, and network errors all fail closed.
     */
    public function verify(?string $token, ?string $remoteIp = null): bool
    {
        if (! $this->enabled()) {
            return true;
        }

        $token = is_string($token) ? trim($token) : '';

        if ($token === '') {
            return false;
        }

        $secret = $this->secretKey();

        if ($secret === null) {
            return false;
        }

        $payload = [
            'secret' => $secret,
            'response' => $token,
        ];

        if (is_string($remoteIp) && trim($remoteIp) !== '') {
            $payload['remoteip'] = trim($remoteIp);
        }

        try {
            $response = Http::asForm()
                ->connectTimeout(3)
                ->timeout(5)
                ->post($this->verifyUrl(), $payload);
        } catch (Throwable $exception) {
            Log::warning('Turnstile verification request failed.', [
                'exception' => $exception::class,
            ]);

            return false;
        }

        if (! $response->successful()) {
            Log::warning('Turnstile verification returned an error response.', [
                'status' => $response->status(),
            ]);

            return false;
        }

        return $response->json('success') === true;
    }

    private function secretKey(): ?string
    {
        return $this->configuredValue('services.turnstile.secret_key');
    }

    private function configuredValue(string $key): ?string
    {
        $value = config($key);

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function verifyUrl(): string
    {
        $url = config('services.turnstile.verify_url');

        return is_string($url) && trim($url) !== '' ? trim($url) : self::VERIFY_URL;
    }
}
