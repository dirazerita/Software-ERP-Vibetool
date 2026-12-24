<?php

use App\Http\Middleware\Bahasa;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // Mesin absensi memakai alamat tetap /iclock tanpa sesi dan tanpa token CSRF.
        then: fn () => Route::group([], base_path('routes/mesin.php')),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->preventRequestForgery(except: ['webhook/*', 'chat/*/kirim', 'masuk/saml/*']);
        $middleware->web(append: [Bahasa::class]);
        $middleware->api(append: [Bahasa::class]);
        $middleware->trustProxies(at: env('TRUSTED_PROXIES'));
        $middleware->redirectGuestsTo('/app/login');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
