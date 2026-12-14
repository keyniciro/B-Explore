<?php

use App\Modules\Wisatawan\Http\Controllers\Api\Auth\LoginController;
use App\Modules\Wisatawan\Http\Controllers\Api\Auth\LogoutController;
use App\Modules\Wisatawan\Http\Controllers\Api\Auth\RegisterController;
use App\Modules\Wisatawan\Http\Controllers\Api\MidtransNotifikasiController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

PortalRoutes::api(function (): void {
    Route::prefix('auth')->group(function (): void {
        Route::post('/register', RegisterController::class);
        Route::post('/login', LoginController::class);
        Route::post('/logout', LogoutController::class)->middleware('auth:sanctum');
    });
    Route::get('/user', fn (Request $request) => $request->user())->middleware('auth:sanctum');

    // Notifikasi HTTP dari Midtrans: tanpa login/CSRF (grup 'api'); status selalu dikonfirmasi ke Midtrans.
    Route::post('/pembayaran/midtrans/notifikasi', MidtransNotifikasiController::class)
        ->middleware('throttle:120,1')
        ->name('pembayaran.midtrans.notifikasi');
});