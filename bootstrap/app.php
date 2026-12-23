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
        // Aplikasi berjalan di belakang reverse proxy di server yang sama (Plesk/nginx): hanya proxy lokal yang dipercaya,
        // agar IP pengunjung diambil dari X-Forwarded-For dan tidak bisa dipalsukan dari luar.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        $middleware->alias([
            'legacy.auth' => \App\Http\Middleware\LegacyAuthenticate::class,
            'admin.auth' => \App\Http\Middleware\AdminAuthenticate::class,
            'role' => \App\Http\Middleware\RequireRole::class,
            'print.access' => \App\Http\Middleware\PrintAccess::class,
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \App\Http\Middleware\NormalizePhoneInput::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
            \App\Http\Middleware\SecurityHeaders::class,
        ], replace: [
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class => \App\Http\Middleware\ValidateNotarisCsrfToken::class,
        ]);

        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
