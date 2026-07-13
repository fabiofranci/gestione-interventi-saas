<?php

use App\Http\Middleware\InitializeTenantBySlug;
use App\Http\Middleware\PersistTenantSlugInSession;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'tenant' => InitializeTenantBySlug::class,
            'tenant.session' => PersistTenantSlugInSession::class,
        ]);
        $middleware->prependToPriorityList(StartSession::class, InitializeTenantBySlug::class);
        $middleware->appendToPriorityList(StartSession::class, PersistTenantSlugInSession::class);
        $middleware->redirectGuestsTo(fn (Request $request): string => route('operator.login', [
            'tenant' => $request->route('tenant'),
        ]));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->routeIs('calendar.*'),
        );
    })->create();
