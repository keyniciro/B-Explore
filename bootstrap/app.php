<?php

use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\SetMitraContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role'  => EnsureUserHasRole::class,
            'mitra' => SetMitraContext::class,
        ]);

        // Tamu dikirim ke login portal yang dituju: mitra atau login umum (wisatawan & admin).
        $middleware->redirectGuestsTo(fn (Request $request) => match (true) {
            $request->is('mitra/dashboard*') => route('mitra.login'),
            default => route('login'),
        });

        // Pengguna yang SUDAH login lalu membuka halaman tamu (/login, /register) dikirim ke beranda rolenya.
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->homeUrl() ?? route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();