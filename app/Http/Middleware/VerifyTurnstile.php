<?php

namespace App\Http\Middleware;

use App\Services\Turnstile;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class VerifyTurnstile
{
    public const ERROR_MESSAGE = 'Verification failed. Complete the security check and try again.';

    public function __construct(private readonly Turnstile $turnstile) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->turnstile->enabled()) {
            return $next($request);
        }

        $token = $request->input('cf-turnstile-response');
        $token = is_string($token) ? trim($token) : '';

        if ($token === '' || ! $this->turnstile->verify($token, $request->ip())) {
            throw ValidationException::withMessages([
                'cf-turnstile-response' => self::ERROR_MESSAGE,
            ]);
        }

        return $next($request);
    }
}
