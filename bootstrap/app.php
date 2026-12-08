<?php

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
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(
                at: $proxies === '*'
                    ? '*'
                    : array_values(array_filter(array_map('trim', explode(',', (string) $proxies)))),
            );
        }

        $middleware->alias([
            'role' => \App\Http\Middleware\RoleMiddleware::class,
            'auth.api' => \App\Http\Middleware\AuthenticateApiToken::class,
            'auth.device' => \App\Http\Middleware\AuthenticateIoTDevice::class,
            'tenant' => \App\Http\Middleware\ResolveTenantContext::class,
            'permission' => \App\Http\Middleware\RequirePermission::class,
            'ability' => \App\Http\Middleware\CheckTokenAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
