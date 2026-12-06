<?php

use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::wisatawan(function (): void {
    Route::livewire('/dashboard', 'wisatawan::dashboard')->name('dashboard');
    Route::livewire('/riwayat-pesanan', 'wisatawan::riwayat-pesanan')->name('pesanan.riwayat');
});