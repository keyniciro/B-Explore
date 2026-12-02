<?php

namespace App\Support\Routing;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Route;

/**
 * Satu-satunya tempat middleware portal didefinisikan. File route modul
 * (app/Modules/{Modul}/routes/*.php) wajib dibungkus salah satu method di sini,
 * sehingga middleware auth/verified/role tidak bisa terlupa.
 */
final class PortalRoutes
{
    /** Halaman publik/tamu (hanya grup 'web'). */
    public static function publik(Closure|string $routes): void
    {
        Route::middleware('web')->group($routes);
    }

    /** API stateless (token Sanctum): prefix /api, memakai grup middleware 'api' (tanpa sesi/CSRF). */
    public static function api(Closure|string $routes): void
    {
        Route::middleware('api')->prefix('api')->group($routes);
    }

    /** Portal wisatawan: harus login, email terverifikasi, role wisatawan. */
    public static function wisatawan(Closure|string $routes): void
    {
        Route::middleware(['web', 'auth', 'verified', 'role:'.User::ROLE_WISATAWAN])
            ->group($routes);
    }

    /** Portal mitra: prefix /mitra, nama route mitra.* (+ MitraContext untuk scope data) */
    public static function mitra(Closure|string $routes): void
    {
        Route::middleware(['web', 'auth', 'verified', 'role:'.User::ROLE_MITRA, 'mitra.context'])
            ->prefix('mitra')
            ->name('mitra.')
            ->group($routes);
    }

    /** Portal admin: prefix /admin, nama route admin.* (tanpa wajib verifikasi email) */
    public static function admin(Closure|string $routes): void
    {
        Route::middleware(['web', 'auth', 'role:'.User::ROLE_ADMIN])
            ->prefix('admin')
            ->name('admin.')
            ->group($routes);
    }
}