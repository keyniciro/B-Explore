<?php

namespace App\Console\Commands;

use App\Support\Pembayaran\MidtransGateway;
use Illuminate\Console\Command;
use Throwable;

class MidtransCek extends Command
{
    protected $signature = 'midtrans:cek';

    protected $description = 'Cek kunci dan koneksi ke Midtrans (membuat Snap token uji Rp 10.000)';

    public function handle(MidtransGateway $gateway): int
    {
        $this->line('Environment : '.($gateway->isProduction() ? 'PRODUCTION' : 'sandbox'));
        $this->line('Server key  : '.substr((string) config('services.midtrans.server_key'), 0, 10).'...');
        $this->line('Client key  : '.substr($gateway->clientKey(), 0, 10).'...');

        if (! $gateway->terkonfigurasi()) {
            $this->error('MIDTRANS_SERVER_KEY atau MIDTRANS_CLIENT_KEY belum terisi di .env.');

            return self::FAILURE;
        }

        try {
            $gateway->buatSnapToken('CEK-'.now()->format('YmdHis').'-'.random_int(100, 999), 10000);
        } catch (Throwable $e) {
            $this->error('Gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info('OK. Snap token uji berhasil dibuat, kunci dan koneksi benar.');

        return self::SUCCESS;
    }
}