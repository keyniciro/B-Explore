<?php

use App\Modules\Mitra\Http\Controllers\Auth\MitraLoginController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::publik(function (): void {
    Route::get('/mitra/login', MitraLoginController::class)->name('mitra.login');
    Route::livewire('/mitra/daftar', 'mitra::daftar')->name('mitra.daftar');
});

PortalRoutes::mitra(function (): void {
    Route::livewire('/dashboard', 'mitra::dashboard')->name('dashboard');
});