<?php

// The admin menu and trip editors load many records at once; PHP's 128M default is too small for them.
if ((int) ini_get('memory_limit') !== -1 && (int) ini_get('memory_limit') < 512) {
    ini_set('memory_limit', '512M');
}

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Visitors reach this API through the website (and a CDN or proxy in front of it), so their own address is in the
        // X-Forwarded-For header. It is believed only from the proxies listed in TRUSTED_PROXIES (comma separated, or * for
        // all when the API can only be reached through them). Without this every visitor shares one address: the rate
        // limits (forms, checkout, PDF downloads) and the IP shown in the emails would be the website's, not the visitor's.
        $middleware->trustProxies(at: array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '127.0.0.1,::1')))));
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
