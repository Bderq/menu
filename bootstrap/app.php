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
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
        ]);

        // Written by the consent banner in plain JS, so Laravel must not try to decrypt it.
        $middleware->encryptCookies(except: [\App\Http\Middleware\TrackVisitor::CONSENT_COOKIE]);

        $middleware->validateCsrfTokens(except: [
            'api/*/review-interaction',
            'api/*/review-interaction/*',
            'telegram/webhook',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
