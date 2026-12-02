<?php

namespace App\Modules\Wisatawan\Data;

/**
 * Ringkasan keranjang wisata tervalidasi untuk satu sesi wisatawan.
 * Hanya menjumlahkan baris yang tersedia (available) ke dalam subtotal.
 */
final readonly class TouristCartView
{
    /**
     * @param  list<TouristCartLine>  $lines
     */
    public function __construct(
        public array $lines,
        public int $subtotal,
        public int $totalQuantity,
        public bool $hasBlockingIssues,
    ) {}

    public function isEmpty(): bool
    {
        return $this->lines === [];
    }

    /**
     * Keranjang siap diproses ke pemesanan jika tidak kosong dan tidak ada item bermasalah.
     */
    public function isCheckoutReady(): bool
    {
        return ! $this->isEmpty() && ! $this->hasBlockingIssues;
    }
}