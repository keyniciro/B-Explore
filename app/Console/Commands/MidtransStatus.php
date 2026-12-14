<?php

namespace App\Console\Commands;

use App\Models\Pesanan;
use App\Support\Pembayaran\MidtransGateway;
use App\Support\Pembayaran\PembayaranService;
use Illuminate\Console\Command;
use Throwable;

class MidtransStatus extends Command
{
    protected $signature = 'midtrans:status {nomor : Nomor pesanan, mis. BEX-20261214-VJKBQQ} {--terapkan : Terapkan hasilnya ke pesanan, sama seperti tombol Cek status}';

    protected $description = 'Tampilkan status sebuah pesanan langsung dari Midtrans (Get Status API)';

    public function handle(MidtransGateway $gateway, PembayaranService $pembayaran): int
    {
        $nomor = (string) $this->argument('nomor');
        $pesanan = Pesanan::where('nomor_pesanan', $nomor)->first();

        $this->line('Pesanan di aplikasi : '.($pesanan?->status ?? 'TIDAK DITEMUKAN'));

        try {
            $payload = $gateway->statusTransaksi($nomor);
        } catch (Throwable $e) {
            $this->error('Gagal bertanya ke Midtrans: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($payload === null) {
            $this->warn('Midtrans            : belum ada transaksi untuk order ini (404).');
            $this->line('Artinya pembeli belum memilih metode bayar di popup, atau nomor pesanannya salah.');

            return self::SUCCESS;
        }

        $baris = [];

        foreach (['transaction_status', 'status_code', 'status_message', 'payment_type', 'fraud_status', 'gross_amount', 'transaction_time', 'settlement_time', 'expiry_time'] as $kunci) {
            if (array_key_exists($kunci, $payload)) {
                $nilai = $payload[$kunci];
                $baris[] = [$kunci, is_scalar($nilai) ? (string) $nilai : (string) json_encode($nilai)];
            }
        }

        $this->table(['Dari Midtrans', 'Nilai'], $baris);

        if ($this->option('terapkan')) {
            if ($pesanan === null) {
                $this->warn('Pesanan tidak ada di aplikasi, tidak ada yang diterapkan.');

                return self::SUCCESS;
            }

            $hasil = $pembayaran->terapkanStatus($pesanan, $payload);
            $this->info('Setelah diterapkan, status pesanan: '.$hasil->status);
        }

        return self::SUCCESS;
    }
}