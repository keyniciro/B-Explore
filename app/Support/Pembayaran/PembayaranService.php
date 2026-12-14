<?php

namespace App\Support\Pembayaran;

use App\Models\ItemPesanan;
use App\Models\JadwalPaket;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\PesananMitra;
use App\Support\Keuangan\DompetService;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Logika pembayaran sebuah pesanan: menyiapkan Snap token, lalu menerapkan status dari Midtrans.
 */
class PembayaranService
{
    public function __construct(
        private readonly MidtransGateway $gateway,
        private readonly DompetService $dompet,
    ) {}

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
     * Tanya Midtrans status terbaru pesanan ini, lalu terapkan. Aman dipanggil berulang
     * (idempotent). Dipakai webhook, pengecekan otomatis halaman bayar, dan tombol manual.
     * Pesanan yang sudah final tidak membuat Midtrans dihubungi lagi.
     */
        public function sinkronDariMidtrans(Pesanan $pesanan): Pesanan
    {
        if ($pesanan->status !== Pesanan::STATUS_MENUNGGU_PEMBAYARAN) {
            return $pesanan;
        }

        $payload = $this->gateway->statusTransaksi($pesanan->nomor_pesanan);

        Log::info('Sinkron status Midtrans', [
            'nomor_pesanan' => $pesanan->nomor_pesanan,
            'ada_transaksi' => $payload !== null,
            'transaction_status' => $payload['transaction_status'] ?? null,
            'status_code' => $payload['status_code'] ?? null,
            'payment_type' => $payload['payment_type'] ?? null,
            'fraud_status' => $payload['fraud_status'] ?? null,
        ]);

        if ($payload === null) {
            return $pesanan;
        }

        return $this->terapkanStatus($pesanan, $payload);
    }
    /**
     * Terapkan jawaban Get Status API ke pesanan. Lunas hanya bila: status_code 200 dan
     * (settlement, atau capture dengan fraud_status accept) dan jumlah cocok dengan total pesanan.
     *
     * @param  array<string, mixed>  $payload
     */
    public function terapkanStatus(Pesanan $pesanan, array $payload): Pesanan
    {
        $status = (string) ($payload['transaction_status'] ?? '');
        $fraud = (string) ($payload['fraud_status'] ?? '');
        $tipe = (string) ($payload['payment_type'] ?? '');

        $berhasil = (string) ($payload['status_code'] ?? '') === '200'
            && ($status === 'settlement' || ($status === 'capture' && $fraud === 'accept'));

        if ($berhasil) {
            if (! $this->jumlahCocok($pesanan, $payload)) {
                Log::error('Midtrans melaporkan lunas tetapi jumlah tidak cocok dengan total pesanan', [
                    'nomor_pesanan' => $pesanan->nomor_pesanan,
                    'gross_amount' => $payload['gross_amount'] ?? null,
                    'total_bayar' => $pesanan->total_bayar,
                ]);

                return $pesanan;
            }

            return $this->tandaiLunas($pesanan, $tipe);
        }

        return match ($status) {
            'expire' => $this->tutup($pesanan, Pesanan::STATUS_KEDALUWARSA, Pembayaran::STATUS_KEDALUWARSA),
            'cancel' => $this->tutup($pesanan, Pesanan::STATUS_DIBATALKAN, Pembayaran::STATUS_GAGAL),
            'pending' => $this->catatMetode($pesanan, $tipe),
            // deny / failure / capture-challenge / refund: dibiarkan. Pembeli masih bisa mencoba
            // lagi sampai batas waktu, dan pesanan ditutup bila Midtrans menyatakan expire/cancel.
            default => $pesanan,
        };
    }

    /**
     * Cek tanda tangan notifikasi (SHA512 dari order_id + status_code + gross_amount + signature
     * secret key). Hanya untuk diagnosa/log: keputusan status tetap dari Get Status API.
     *
     * @param  array<string, mixed>  $payload
     */
    public function tandaTanganValid(array $payload): bool
    {
        $kunci = (string) config('services.midtrans.signature_secret_key');
        $tanda = (string) ($payload['signature_key'] ?? '');

        if ($kunci === '' || $tanda === '') {
            return false;
        }

        $hitung = hash('sha512',
            (string) ($payload['order_id'] ?? '')
            .(string) ($payload['status_code'] ?? '')
            .(string) ($payload['gross_amount'] ?? '')
            .$kunci);

        return hash_equals($hitung, $tanda);
    }

    /** @param  array<string, mixed>  $payload */
    private function jumlahCocok(Pesanan $pesanan, array $payload): bool
    {
        return (int) round((float) ($payload['gross_amount'] ?? 0)) === (int) $pesanan->total_bayar;
    }

    private function catatMetode(Pesanan $pesanan, string $tipe): Pesanan
    {
        if ($tipe !== '') {
            Pembayaran::where('pesanan_id', $pesanan->id)->update(['metode' => mb_substr($tipe, 0, 30)]);
        }

        return $pesanan;
    }

    private function tandaiLunas(Pesanan $pesanan, string $tipe): Pesanan
    {
        return DB::transaction(function () use ($pesanan, $tipe): Pesanan {
            $terkunci = Pesanan::whereKey($pesanan->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status === Pesanan::STATUS_MENUNGGU_PEMBAYARAN) {
                $terkunci->update(['status' => Pesanan::STATUS_DIBAYAR, 'dibayar_pada' => now()]);

                $ubah = ['status' => Pembayaran::STATUS_BERHASIL, 'dibayar_pada' => now()];

                if ($tipe !== '') {
                    $ubah['metode'] = mb_substr($tipe, 0, 30);
                }

                Pembayaran::where('pesanan_id', $terkunci->id)->update($ubah);

                // Dana masuk dompet mitra setelah lunas (idempoten per pesanan_mitra).
                PesananMitra::withoutGlobalScopes()
                    ->where('pesanan_id', $terkunci->id)
                    ->get()
                    ->each(fn (PesananMitra $pm) => $this->dompet->kreditDariPesanan($pm));
            } elseif (in_array($terkunci->status, [Pesanan::STATUS_KEDALUWARSA, Pesanan::STATUS_DIBATALKAN], true)) {
                Log::critical('Pembayaran masuk untuk pesanan yang sudah ditutup, perlu ditinjau manual', [
                    'nomor_pesanan' => $terkunci->nomor_pesanan,
                    'status_pesanan' => $terkunci->status,
                ]);
            }

            return $terkunci->refresh();
        });
    }

    private function tutup(Pesanan $pesanan, string $statusPesanan, string $statusBayar): Pesanan
    {
        return DB::transaction(function () use ($pesanan, $statusPesanan, $statusBayar): Pesanan {
            $terkunci = Pesanan::whereKey($pesanan->id)->lockForUpdate()->firstOrFail();

            // Hanya pesanan yang masih menunggu yang ditutup; dengan begitu kuota kembali tepat sekali.
            if ($terkunci->status !== Pesanan::STATUS_MENUNGGU_PEMBAYARAN) {
                return $terkunci;
            }

            $terkunci->update(['status' => $statusPesanan]);
            Pembayaran::where('pesanan_id', $terkunci->id)->update(['status' => $statusBayar]);
            $this->kembalikanKuota($terkunci);

            return $terkunci->refresh();
        });
    }

    /**
     * Kuota jadwal paket dipotong saat checkout; kembalikan bila pesanan ditutup tanpa lunas.
     * (Kuota tiket harian dihitung dari item pesanan aktif, jadi lepas dengan sendirinya.)
     */
    private function kembalikanKuota(Pesanan $pesanan): void
    {
        $bagian = PesananMitra::withoutGlobalScopes()->where('pesanan_id', $pesanan->id)->select('id');

        $item = ItemPesanan::whereIn('pesanan_mitra_id', $bagian)->whereNotNull('jadwal_paket_id')->get();

        foreach ($item as $baris) {
            $jadwal = JadwalPaket::whereKey($baris->jadwal_paket_id)->lockForUpdate()->first();

            if ($jadwal === null) {
                continue;
            }

            $jadwal->kuota_terisi = max(0, $jadwal->kuota_terisi - (int) $baris->jumlah);

            if ($jadwal->status === JadwalPaket::STATUS_PENUH && $jadwal->kuota_terisi < $jadwal->kuota) {
                $jadwal->status = JadwalPaket::STATUS_DIBUKA;
            }

            $jadwal->save();
        }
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