<?php

use App\Http\Middleware\EnsureApiAccountIsActive;
use App\Http\Middleware\EnsurePatientProfileIsComplete;
use App\Http\Middleware\EnsureWebAccountIsActive;
use App\Http\Middleware\PreventBackHistory;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(
    basePath: dirname(__DIR__)
)
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {

        $middleware->trustProxies(
            at: ['127.0.0.1'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        $middleware->prepend(SecurityHeaders::class);

        $middleware->web(append: [
            PreventBackHistory::class,
            EnsureWebAccountIsActive::class,
        ]);

        $middleware->alias([
            'role' => RoleMiddleware::class,

            'api.account.active' =>
            EnsureApiAccountIsActive::class,

            'patient.profile.complete' =>
            EnsurePatientProfileIsComplete::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {

        $exceptions->shouldRenderJsonWhen(
            fn(Request $request) =>
            $request->is('api/*')
                || $request->expectsJson(),
        );
    })
    ->create();
