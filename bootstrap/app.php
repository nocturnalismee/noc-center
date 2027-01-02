<?php

use App\Http\Middleware\AuthenticateAgentToken;
use App\Http\Middleware\EnsureIngestBodySize;
use App\Http\Middleware\EnsureInventoryBodySize;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ThrottleIngest;
use App\Http\Middleware\ThrottleIngestFailures;
use App\Http\Middleware\ThrottleInventory;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/login');

        // Password-reset links are built from the request host. Restrict
        // accepted Host headers to APP_URL (and its subdomains) so a forged
        // Host cannot redirect a reset token to another origin.
        $middleware->trustHosts();

        // Trusted proxies are configured in config/trustedproxy.php and read
        // by Laravel's TrustProxies middleware at request time. Keeping the
        // value in config makes it survive `php artisan config:cache`; calling
        // env() here would silently see an empty value on a cached app.

        // Global so unmatched routes, route-model-binding 404s, and rendered
        // exceptions also carry the CSP/security headers. The routing pipeline
        // converts exceptions to responses before they bubble out here.
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            EnsureUserIsActive::class,
            EnsurePasswordChanged::class,
        ]);

        $middleware->alias([
            'ingest.size' => EnsureIngestBodySize::class,
            'ingest.rate' => ThrottleIngestFailures::class,
            'ingest.auth' => AuthenticateAgentToken::class,
            'ingest.throttle' => ThrottleIngest::class,
            'inventory.size' => EnsureInventoryBodySize::class,
            'inventory.throttle' => ThrottleInventory::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
