<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // ✅ Add auto-archive middleware globally
        $middleware->append(\App\Http\Middleware\AutoArchiveMoviesMiddleware::class);
        
        // Or add to specific groups:
        // $middleware->group('web', [
        //     \App\Http\Middleware\AutoArchiveMoviesMiddleware::class,
        // ]);
        
        // $middleware->group('api', [
        //     \App\Http\Middleware\AutoArchiveMoviesMiddleware::class,
        // ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();