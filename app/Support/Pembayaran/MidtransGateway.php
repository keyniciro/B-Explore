<?php

namespace App\Support\Pembayaran;

use Midtrans\Config;
use Midtrans\Snap;
use RuntimeException;

/**
 * Satu-satunya pintu ke Midtrans. Semua panggilan ke library midtrans-php lewat sini,
 * supaya kunci dan konfigurasi diatur di satu tempat dan gampang di-fake saat test.
 */
class MidtransGateway
{
    public function terkonfigurasi(): bool
    {
        return filled(config('services.midtrans.server_key'))
            && filled(config('services.midtrans.client_key'));
    }

    public function isProduction(): bool
    {
        return (bool) config('services.midtrans.is_production');
    }

    public function clientKey(): string
    {
        return (string) config('services.midtrans.client_key');
    }

    /**
     * Minta Snap token ke Midtrans. Melempar exception bila kunci salah atau koneksi gagal.
     */
    public function buatSnapToken(string $orderId, int $jumlah): string
    {
        $this->terapkanKonfigurasi();

        return Snap::getSnapToken([
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $jumlah,
            ],
        ]);
    }

    /**
     * Buat transaksi Snap lengkap (rincian item, data pembeli, batas waktu bayar).
     *
     * @param  list<array{id: string, price: int, quantity: int, name: string}>  $item
     * @param  array{first_name: string, email: string}  $pelanggan
     * @return array{token: string, redirect_url: string}
     */
    public function buatTransaksiSnap(string $orderId, int $jumlah, array $item, array $pelanggan, int $expiryMenit): array
    {
        $this->terapkanKonfigurasi();

        $hasil = Snap::createTransaction([
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $jumlah,
            ],
            'item_details' => $item,
            'customer_details' => $pelanggan,
            'expiry' => [
                'unit' => 'minutes',
                'duration' => $expiryMenit,
            ],
        ]);

        return [
            'token' => (string) $hasil->token,
            'redirect_url' => (string) $hasil->redirect_url,
        ];
    }

    private function terapkanKonfigurasi(): void
    {
        if (! $this->terkonfigurasi()) {
            throw new RuntimeException('Kunci Midtrans belum diisi di .env (MIDTRANS_SERVER_KEY dan MIDTRANS_CLIENT_KEY).');
        }

        Config::$serverKey = (string) config('services.midtrans.server_key');
        Config::$isProduction = $this->isProduction();
        Config::$isSanitized = true;
        Config::$is3ds = true;
    }
}