<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Admin-only system: keep every response out of search engines.
        $middleware->append(\App\Http\Middleware\NoIndex::class);
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        // Re-check the signed-in account on every request (deactivated / non-admin = no access).
        $middleware->web(append: [\App\Http\Middleware\EnsureActiveAdmin::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
