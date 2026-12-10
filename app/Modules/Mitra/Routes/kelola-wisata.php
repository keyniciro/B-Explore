<?php

use App\Support\Routing\PortalRoutes;
use Illuminate\Support\Facades\Route;

/*
 * Kelola paket wisata & jenis tiket oleh mitra. File terpisah agar route modul yang sudah ada
 * tidak diubah. Dibungkus PortalRoutes::mitra => auth, verified, role mitra aktif, prefix /mitra.
 */
PortalRoutes::mitra(function (): void {
    Route::livewire('/kelola/paket', 'mitra::paket')->name('kelola.paket');
    Route::livewire('/kelola/tiket', 'mitra::tiket')->name('kelola.tiket');
});
