<?php

use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\CheckResourcePermission;
use App\Http\Middleware\RequirePermission;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        // Reverse proxies terminate HTTPS and pass the original scheme in X-Forwarded-Proto.
        $middleware->trustProxies(at: '*');
        // Keeps late requests carrying a pre-login cookie from overwriting a fresh login cookie.
        $middleware->web(replace: [
            \Illuminate\Session\Middleware\StartSession::class => \App\Http\Middleware\StartSession::class,
        ]);
        $middleware->alias([
            'api-key'             => AuthenticateApiKey::class,
            'super-admin'         => EnsureSuperAdmin::class,
            'resource.permission' => CheckResourcePermission::class,
            'permission'          => RequirePermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Without a websocket server every chat message would log this; once an hour is enough
        $exceptions->throttle(fn (Throwable $e) => $e instanceof BroadcastException ? Limit::perHour(1) : null);
    })->create();
