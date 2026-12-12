<?php

namespace App\Support\Tenancy;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** Untuk komponen Livewire portal mitra: cek mitra aktif dan isi context di setiap request. */
trait IsiMitraContext
{
    public function bootedIsiMitraContext(): void
    {
        app(MitraContext::class)->aktifkanUntuk(Auth::user()); // 403 bila bukan mitra aktif
    }

    public function dehydrateIsiMitraContext(): void
    {
        app(MitraContext::class)->clear();
    }

    public function exceptionIsiMitraContext(\Throwable $e, $stopPropagation): void
    {
        // Error validasi masih lanjut render, jadi context dipertahankan sampai dehydrate.
        if (! $e instanceof ValidationException) {
            app(MitraContext::class)->clear();
        }
    }
}