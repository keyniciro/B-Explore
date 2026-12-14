<?php

namespace App\Modules\Wisatawan\Services;

use App\Models\ItemPesanan;
use App\Models\JadwalPaket;
use App\Models\JenisTiket;
use App\Models\KeranjangItem;
use App\Models\Mitra;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\PesananMitra;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Checkout keranjang -> pesanan berstatus MENUNGGU PEMBAYARAN. Semua dalam SATU transaksi
 * database: pesanan -> pesanan_mitra (dipecah per mitra, komisi di-snapshot) -> item_pesanan,
 * catatan pembayaran (menunggu, dengan batas waktu bayar), kuota jadwal terpotong (menahan
 * kuota), lalu keranjang dikosongkan.
 * Pesanan baru menjadi lunas lewat Midtrans (lihat Support\Pembayaran). Selama belum lunas,
 * bagian mitra tidak terlihat di dashboard mitra (scope 'lunas' di PesananMitra).
 * Kredit ke dompet mitra dilakukan saat pembayaran berhasil (callback Midtrans), bukan saat checkout.
 */
class CheckoutService
{
    public const METODE_MIDTRANS = 'midtrans';

    public function __construct(
        private readonly TouristCartService $cart,
    ) {}

    /**
     * @throws InvalidArgumentException bila keranjang kosong / ada item bermasalah (pesan siap tampil)
     */
    public function checkout(User $user): Pesanan
    {
        return DB::transaction(function () use ($user): Pesanan {
            // Kunci baris keranjang user: klik ganda / dua tab tidak membuat dua pesanan.
            $rows = KeranjangItem::where('pengguna_id', $user->id)->lockForUpdate()->get();
            if ($rows->isEmpty()) {
                throw new InvalidArgumentException('Keranjang masih kosong.');
            }

            // Kunci produk yang punya kuota agar pembeli bersamaan diproses bergantian.
            JenisTiket::whereIn('id', $rows->where('jenis_produk', KeranjangItem::JENIS_TIKET)->pluck('produk_id'))
                ->lockForUpdate()->get();
            JadwalPaket::whereIn('paket_id', $rows->where('jenis_produk', KeranjangItem::JENIS_PAKET)->pluck('produk_id'))
                ->lockForUpdate()->get();

            // Revalidasi penuh (harga, status, tanggal, kuota) di dalam kunci.
            $view = $this->cart->view($user);
            if (! $view->isCheckoutReady()) {
                throw new InvalidArgumentException(
                    'Ada item di keranjang yang tidak dapat dipesan. Hapus atau perbaiki item tersebut terlebih dahulu.'
                );
            }

            $perMitra = collect($view->lines)->groupBy('tenantId');
            $mitra = Mitra::whereIn('id', $perMitra->keys())->get()->keyBy('id');

            $pesanan = Pesanan::create([
                'nomor_pesanan' => $this->nomorPesanan(),
                'pengguna_id' => $user->id,
                'status' => Pesanan::STATUS_MENUNGGU_PEMBAYARAN,
                'subtotal' => $view->subtotal,
                'biaya_layanan' => 0,
                'total_bayar' => $view->subtotal,
            ]);

            foreach ($perMitra as $tenantId => $lines) {
                $subtotalMitra = (int) $lines->sum('lineTotal');
                $persen = (float) ($mitra->get($tenantId)?->persentase_komisi ?? 0);
                $komisi = (int) round($subtotalMitra * $persen / 100);

                $pesananMitra = PesananMitra::create([
                    'pesanan_id' => $pesanan->id,
                    'tenant_id' => $tenantId,
                    'status' => PesananMitra::STATUS_MENUNGGU,
                    'subtotal' => $subtotalMitra,
                    'persentase_komisi_snapshot' => $persen,
                    'nominal_komisi' => $komisi,
                    'nominal_diterima_mitra' => $subtotalMitra - $komisi,
                ]);

                foreach ($lines as $line) {
                    $isTiket = $line->itemType === 'ticket';

                    ItemPesanan::create([
                        'pesanan_mitra_id' => $pesananMitra->id,
                        'jenis_produk' => $isTiket ? KeranjangItem::JENIS_TIKET : KeranjangItem::JENIS_PAKET,
                        'jenis_tiket_id' => $isTiket ? $line->itemId : null,
                        'paket_id' => $isTiket ? null : $line->itemId,
                        'jadwal_paket_id' => $line->jadwalPaketId,
                        'nama_produk_snapshot' => mb_substr($line->title, 0, 150),
                        'harga_satuan_snapshot' => $line->unitPrice,
                        'jumlah' => $line->quantity,
                        'subtotal' => $line->lineTotal,
                        'tanggal_kunjungan' => $line->departureDate,
                    ]);

                    if ($line->jadwalPaketId !== null) {
                        JadwalPaket::whereKey($line->jadwalPaketId)->increment('kuota_terisi', $line->quantity);
                        JadwalPaket::whereKey($line->jadwalPaketId)
                            ->whereColumn('kuota_terisi', '>=', 'kuota')
                            ->update(['status' => JadwalPaket::STATUS_PENUH]);
                    }
                }
            }

            Pembayaran::create([
                'pesanan_id' => $pesanan->id,
                'metode' => self::METODE_MIDTRANS,
                'referensi' => $pesanan->nomor_pesanan,
                'jumlah_bayar' => $view->subtotal,
                'status' => Pembayaran::STATUS_MENUNGGU,
                'kedaluwarsa_pada' => now()->addMinutes($this->batasBayarMenit()),
            ]);

            $this->cart->clear($user);

            return $pesanan;
        });
    }

    private function batasBayarMenit(): int
    {
        return max(1, (int) config('services.midtrans.expiry_menit', 60));
    }

    private function nomorPesanan(): string
    {
        do {
            $nomor = 'BEX-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
        } while (Pesanan::where('nomor_pesanan', $nomor)->exists());

        return $nomor;
    }
}