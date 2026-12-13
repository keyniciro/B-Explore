<?php

namespace App\Support\Pembayaran;

use App\Models\Pembayaran;
use App\Models\Pesanan;
use DomainException;

/**
 * Logika pembayaran sebuah pesanan. Tahap ini: menyiapkan Snap token (idempotent).
 */
class PembayaranService
{
    public function __construct(private readonly MidtransGateway $gateway) {}

    /**
     * Pastikan pesanan yang menunggu pembayaran punya Snap token. Aman dipanggil berulang:
     * bila token sudah ada, Midtrans tidak dihubungi lagi.
     *
     * @throws DomainException bila pesanan sudah tidak bisa dibayar (pesan siap tampil)
     */
    public function siapkanSnap(Pesanan $pesanan): Pembayaran
    {
        $pembayaran = Pembayaran::where('pesanan_id', $pesanan->id)->first();

        if ($pembayaran === null) {
            throw new DomainException('Data pembayaran pesanan tidak ditemukan.');
        }

        if ($pesanan->status !== Pesanan::STATUS_MENUNGGU_PEMBAYARAN
            || $pembayaran->status !== Pembayaran::STATUS_MENUNGGU) {
            throw new DomainException('Pesanan ini sudah tidak menunggu pembayaran.');
        }

        $batas = $pembayaran->kedaluwarsa_pada;

        if ($batas === null || $batas->isPast()) {
            throw new DomainException('Batas waktu pembayaran pesanan ini sudah lewat.');
        }

        if (filled($pembayaran->snap_token)) {
            return $pembayaran;
        }

        $pesanan->loadMissing(['pengguna', 'mitraPesanan.item']);

        // Sisa waktu dihitung dari batas kita sendiri, supaya batas di Midtrans tidak lebih lama.
        $sisaMenit = max(1, (int) ceil(abs(now()->diffInSeconds($batas)) / 60));

        $hasil = $this->gateway->buatTransaksiSnap(
            $pesanan->nomor_pesanan,
            (int) $pesanan->total_bayar,
            $this->itemSnap($pesanan),
            [
                'first_name' => mb_substr((string) $pesanan->pengguna?->name, 0, 100),
                'email' => (string) $pesanan->pengguna?->email,
            ],
            $sisaMenit,
        );

        // Simpan hanya bila belum diisi tab/permintaan lain; yang menang dipakai bersama.
        Pembayaran::whereKey($pembayaran->id)->whereNull('snap_token')->update([
            'snap_token' => $hasil['token'],
            'snap_redirect_url' => $hasil['redirect_url'],
        ]);

        return $pembayaran->refresh();
    }

    /**
     * Rincian item untuk Midtrans. Jumlah semua item harus sama dengan total yang ditagihkan,
     * jadi selisih (mis. biaya layanan) dimasukkan sebagai satu baris tambahan.
     *
     * @return list<array{id: string, price: int, quantity: int, name: string}>
     */
    private function itemSnap(Pesanan $pesanan): array
    {
        $item = $pesanan->mitraPesanan
            ->flatMap(fn ($bagian) => $bagian->item)
            ->map(fn ($baris): array => [
                'id' => 'ITEM-'.$baris->id,
                'price' => (int) $baris->harga_satuan_snapshot,
                'quantity' => (int) $baris->jumlah,
                'name' => mb_substr((string) $baris->nama_produk_snapshot, 0, 50),
            ])
            ->values()
            ->all();

        $selisih = (int) $pesanan->total_bayar
            - (int) array_sum(array_map(fn (array $i): int => $i['price'] * $i['quantity'], $item));

        if ($selisih < 0) {
            throw new DomainException('Rincian item pesanan tidak cocok dengan total pembayaran.');
        }

        if ($selisih > 0) {
            $item[] = ['id' => 'BIAYA', 'price' => $selisih, 'quantity' => 1, 'name' => 'Biaya lainnya'];
        }

        return $item;
    }
}