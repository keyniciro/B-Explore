<?php

use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

// /admin/dashboard → admin.dashboard, /admin/verifikasi-mitra → admin.verifikasi-mitra,
// /admin/pencairan-dana → admin.pencairan-dana
PortalRoutes::admin(function (): void {
    Route::livewire('/dashboard', 'admin::dashboard')->name('dashboard');
    Route::livewire('/verifikasi-mitra', 'admin::verifikasi-mitra')->name('verifikasi-mitra');
    Route::livewire('/pencairan-dana', 'admin::pencairan-dana')->name('pencairan-dana');
});
