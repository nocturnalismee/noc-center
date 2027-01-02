<?php

namespace App\Http\Middleware;

use App\Http\Middleware\Concerns\RejectsIngestRequests;
use App\Models\ServerToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class ThrottleInventory
{
    use RejectsIngestRequests;

    public function handle(Request $request, Closure $next): Response
    {
        /** @var ServerToken $token */
        $token = $request->attributes->get('noc_token');

        $key = 'inventory:token:'.$token->getKey();

        if (RateLimiter::tooManyAttempts($key, (int) config('vulnerabilities.inventory.per_token_per_minute'))) {
            return $this->rateLimited($key);
        }

        RateLimiter::hit($key, 60);

        return $next($request);
    }
}
