<?php

// The admin menu and trip editors load many records at once; PHP's 128M default is too small for them.
if ((int) ini_get('memory_limit') !== -1 && (int) ini_get('memory_limit') < 512) {
    ini_set('memory_limit', '512M');
}

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->replace(TrustProxies::class, App\Http\Middleware\TrustProxies::class);
        $middleware->append(SecurityHeaders::class);
        $middleware->api(append: [App\Http\Middleware\FillReviewTotal::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
