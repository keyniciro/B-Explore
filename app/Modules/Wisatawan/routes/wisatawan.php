<?php

use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

PortalRoutes::wisatawan(function (): void {
    Route::livewire('/dashboard', 'wisatawan::dashboard')->name('dashboard');
    Route::livewire('/keranjang', 'wisatawan::keranjang')->name('keranjang');
    Route::livewire('/pesanan/{nomor}/bayar', 'wisatawan::bayar')->name('pesanan.bayar');
    Route::livewire('/riwayat-pesanan', 'wisatawan::riwayat-pesanan')->name('pesanan.riwayat');
    Route::livewire('/tentang-kami', 'wisatawan::tentang-kami')->name('tentang-kami');
});