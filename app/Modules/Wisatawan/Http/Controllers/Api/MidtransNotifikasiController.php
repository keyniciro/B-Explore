<?php

namespace App\Modules\Wisatawan\Http\Controllers\Api;

use App\Models\Pesanan;
use App\Support\Pembayaran\PembayaranService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Penerima notifikasi HTTP dari Midtrans. Isi notifikasi TIDAK dipercaya: yang menentukan status
 * adalah jawaban Get Status API yang diminta server kita sendiri ("challenge response").
 */
class MidtransNotifikasiController
{
    public function __invoke(Request $request, PembayaranService $pembayaran): JsonResponse
    {
        $payload = $request->all();
        $orderId = (string) ($payload['order_id'] ?? '');

        if ($orderId === '') {
            return response()->json(['ok' => false, 'pesan' => 'order_id kosong'], 400);
        }

        Log::info('Notifikasi Midtrans diterima', [
            'order_id' => $orderId,
            'transaction_status' => $payload['transaction_status'] ?? null,
            'status_code' => $payload['status_code'] ?? null,
            'tanda_tangan_valid' => $pembayaran->tandaTanganValid($payload),
        ]);

        $pesanan = Pesanan::where('nomor_pesanan', $orderId)->first();

        if ($pesanan === null) {
            // Notifikasi uji dari dashboard memakai order_id acak: balas 200 supaya tidak diulang.
            return response()->json(['ok' => true, 'pesan' => 'order tidak dikenal']);
        }

        try {
            $hasil = $pembayaran->sinkronDariMidtrans($pesanan);
        } catch (Throwable $e) {
            report($e);

            // 500: Midtrans akan mengirim ulang notifikasi ini.
            return response()->json(['ok' => false], 500);
        }

        return response()->json(['ok' => true, 'status' => $hasil->status]);
    }
}