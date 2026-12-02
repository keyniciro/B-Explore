<?php

use App\Modules\Wisatawan\Http\Controllers\WisatawanDashboardController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::wisatawan(function (): void {
    Route::livewire('/dashboard', 'wisatawan::dashboard')->name('dashboard');

    Route::prefix('keranjang')
        ->name('cart.')
        ->group(function (): void {
            Route::post('/tambah', [WisatawanDashboardController::class, 'addToCart'])->name('add');
            Route::patch('/item/{lineKey}', [WisatawanDashboardController::class, 'updateCartItem'])->name('update');
            Route::delete('/item/{lineKey}', [WisatawanDashboardController::class, 'removeCartItem'])->name('remove');
            Route::delete('/kosongkan', [WisatawanDashboardController::class, 'clearCart'])->name('clear');
        });
});