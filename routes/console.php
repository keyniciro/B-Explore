<?php

use App\Models\Pesanan;
use App\Models\PesananMitra;
use App\Models\TransaksiDompet;
use App\Support\Keuangan\DompetService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Kreditkan ke dompet mitra pesanan yang sudah dibayar SEBELUM fitur dompet ada.
 * Aman dijalankan berulang: pesanan yang sudah pernah dikredit dilewati.
 */
Artisan::command('dompet:sinkron', function (DompetService $dompet): void {
    $dikredit = 0;

    PesananMitra::query()
        ->where('status', '!=', PesananMitra::STATUS_DIBATALKAN)
        ->whereHas('pesanan', fn ($q) => $q->whereIn('status', [
            Pesanan::STATUS_DIBAYAR, Pesanan::STATUS_DIPROSES, Pesanan::STATUS_SELESAI,
        ]))
        ->whereNotIn('id', TransaksiDompet::query()
            ->where('tipe', TransaksiDompet::TIPE_KREDIT)
            ->whereNotNull('pesanan_mitra_id')
            ->select('pesanan_mitra_id'))
        ->orderBy('id')
        ->each(function (PesananMitra $pesananMitra) use ($dompet, &$dikredit): void {
            if ($dompet->kreditDariPesanan($pesananMitra)) {
                $dikredit++;
            }
        });

    $this->info("Selesai: {$dikredit} pesanan mitra dikreditkan ke dompet.");
})->purpose('Kreditkan pesanan lama yang belum masuk dompet mitra');
