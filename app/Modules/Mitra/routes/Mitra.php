<?php

use App\Modules\Mitra\Http\Controllers\Auth\MitraLoginController;
use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

/*
 * Route modul Mitra. Pemrosesan login mitra memakai endpoint Fortify (POST /login dengan
 * portal=mitra); modul ini hanya memiliki halaman dan dashboard-nya.
 *
 * Halaman kelola paket & tiket (/mitra/kelola/paket, /mitra/kelola/tiket) didaftarkan di
 * routes/kelola-wisata.php. Jangan didaftarkan ulang di sini supaya alamatnya tidak dobel.
 */

// Halaman tamu: form login mitra.
PortalRoutes::publik(function (): void {
    Route::get('/mitra/login', MitraLoginController::class)->name('mitra.login');
});

// Pendaftaran mitra: hanya untuk wisatawan yang sudah login & terverifikasi.
PortalRoutes::wisatawan(function (): void {
    Route::livewire('/mitra/daftar', 'mitra::daftar')->name('mitra.daftar');
});

// Portal mitra: /mitra/*, nama route mitra.*
PortalRoutes::mitra(function (): void {
    Route::livewire('/dashboard', 'mitra::dashboard')->name('dashboard');
    Route::livewire('/destinasi', 'mitra::destinasi')->name('destinasi');
});