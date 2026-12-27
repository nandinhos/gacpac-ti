<?php

use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RejectInvalidInput;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            AddLinkHeadersForPreloadedAssets::class,
            EnsureUserIsActive::class,
            RejectInvalidInput::class,
        ]);
        $middleware->api(append: [
            RejectInvalidInput::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Sem o cabeçalho Accept, a API redirecionaria em vez de responder 422
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
    })->create();
