<?php

use App\Support\Auth\EnsureUserHasRole;
use App\Support\Tenancy\SetMitraContext;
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
            'role' => EnsureUserHasRole::class,
            'mitra.context' => SetMitraContext::class,
            'mitra' => \App\Http\Middleware\SetMitraContext::class, // dari kennzac, tidak dipakai portal mitra
        ]);

        // Tamu yang membuka halaman kelola mitra dikirim ke login mitra; selain itu ke login wisatawan.
        $middleware->redirectGuestsTo(fn (Request $request) => ($request->is('mitra/*') && ! $request->is('mitra/daftar') && ! $request->is('mitra/login'))
            ? route('mitra.login')
            : route('login'));

        // Pengguna yang SUDAH login lalu membuka halaman tamu (/login, /register) dikirim ke beranda rolenya.
        $middleware->redirectUsersTo(fn (Request $request) => $request->user()?->homeUrl() ?? route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();