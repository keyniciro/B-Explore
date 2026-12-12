<?php

namespace App\Modules\Mitra\Services;

use App\Models\PesananMitra;
use Illuminate\Support\Facades\DB;

/**
 * Aturan saldo dompet mitra.
 * Wajib dipanggil di dalam DB::transaction milik pemanggil: service ini tidak membuka transaksi sendiri.
 */
class DompetService
{
    /** Tambah saldo + catat 'kredit'. Tidak melakukan apa-apa bila pesanan sudah dikreditkan. */
    public function kreditkan(PesananMitra $pm, string $nomor): void
    {
        $tenantId = (int) $pm->tenant_id;

        if ($this->sudahDikreditkan($pm->id, $tenantId)) {
            return;
        }

        $dompet = DB::table('dompet_mitra')
            ->where('tenant_id', $tenantId)
            ->lockForUpdate()
            ->first();

        if (! $dompet) {
            DB::table('dompet_mitra')->insert([
                'tenant_id' => $tenantId,
                'saldo' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $saldoSebelum = 0;
        } else {
            $saldoSebelum = (int) $dompet->saldo;
        }

        $nominal = (int) $pm->nominal_diterima_mitra;

        $this->simpanMutasi(
            $pm,
            'kredit',
            $nominal,
            $saldoSebelum + $nominal,
            "Hasil penjualan bersih pesanan {$nomor} (dipotong komisi Rp ".number_format($pm->nominal_komisi, 0, ',', '.').')',
        );
    }

    /**
     * Kurangi saldo + catat 'debit'. Tidak melakukan apa-apa bila belum pernah dikreditkan.
     *
     * @return string|null pesan error bila ditolak (saldo tidak cukup), null bila berhasil
     */
    public function tarikKembali(PesananMitra $pm, string $nomor): ?string
    {
        $tenantId = (int) $pm->tenant_id;

        if (! $this->sudahDikreditkan($pm->id, $tenantId)) {
            return null;
        }

        $nominal = (int) $pm->nominal_diterima_mitra;

        $dompet = DB::table('dompet_mitra')
            ->where('tenant_id', $tenantId)
            ->lockForUpdate()
            ->first();

        $saldoSebelum = (int) ($dompet->saldo ?? 0);

        // Saldo tidak boleh minus (mis. sebagian sudah dicairkan).
        if ($saldoSebelum < $nominal) {
            return "Pesanan {$nomor} tidak bisa dibatalkan: saldo dompet (Rp ".number_format($saldoSebelum, 0, ',', '.').') lebih kecil dari Rp '.number_format($nominal, 0, ',', '.').' yang sudah dikreditkan. Hubungi admin.';
        }

        $this->simpanMutasi($pm, 'debit', $nominal, $saldoSebelum - $nominal, "Koreksi: centang pesanan {$nomor} dibatalkan");

        return null;
    }

    private function simpanMutasi(PesananMitra $pm, string $tipe, int $jumlah, int $saldoSetelah, string $keterangan): void
    {
        DB::table('dompet_mitra')
            ->where('tenant_id', $pm->tenant_id)
            ->update(['saldo' => $saldoSetelah, 'updated_at' => now()]);

        DB::table('transaksi_dompet')->insert([
            'tenant_id' => $pm->tenant_id,
            'tipe' => $tipe,
            'jumlah' => $jumlah,
            'saldo_setelah' => $saldoSetelah,
            'keterangan' => $keterangan,
            'pesanan_mitra_id' => $pm->id,
            'pencairan_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** True bila nominal pesanan ini sedang tercatat di dompet (total kredit dikurangi debit > 0). */
    private function sudahDikreditkan(int $pesananMitraId, int $tenantId): bool
    {
        $total = fn (string $tipe): int => (int) DB::table('transaksi_dompet')
            ->where('tenant_id', $tenantId)
            ->where('pesanan_mitra_id', $pesananMitraId)
            ->where('tipe', $tipe)
            ->sum('jumlah');

        return ($total('kredit') - $total('debit')) > 0;
    }
}