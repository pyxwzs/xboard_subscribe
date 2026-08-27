<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        then: function () {
            // No "web" middleware (session/cookie encryption) — avoids APP_KEY/storage footguns
            Route::middleware([])
                ->group(base_path('routes/web.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        //
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (\App\Exceptions\ApiException $e) {
            return response($e->getMessage() ?: 'error', $e->getCode() ?: 400)
                ->header('Content-Type', 'text/plain');
        });
    })->create();
