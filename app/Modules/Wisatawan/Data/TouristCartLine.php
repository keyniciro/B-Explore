<?php

namespace App\Modules\Wisatawan\Data;

/**
 * Representasi 1 baris item keranjang wisata HASIL REVALIDASI dari database.
 * Nilai unitPrice dan lineTotal tidak pernah diambil mentah dari browser, melainkan
 * dihitung ulang di server agar manipulasi harga dari sisi klien tidak mempan.
 */
final readonly class TouristCartLine
{
    /** Pesan untuk kode masalah yang MEMBLOKIR pemesanan. */
    private const MESSAGES = [
        'unavailable' => 'Item sedang tidak tersedia.',
        'date_invalid' => 'Tanggal tidak valid atau tidak berlaku untuk item ini.',
        'quota' => 'Kuota pada tanggal ini tidak mencukupi.',
        'participants' => 'Jumlah peserta di luar batas minimum/maksimum paket.',
        'own_product' => 'Anda tidak dapat membeli produk milik mitra Anda sendiri.',
    ];

    /**
     * @param  list<string>  $issues  mis. unavailable|date_invalid|quota|participants|own_product|price_changed
     */
    public function __construct(
        public string $lineKey,
        public string $itemType,      // package | ticket
        public int $itemId,
        public string $title,
        public string $subtitle,
        public string $departureDate,
        public int $quantity,
        public int $unitPrice,
        public int $priceAtAdd,
        public int $lineTotal,
        public bool $available,
        public array $issues,
        public ?string $note = null,
        public int $tenantId = 0,
        public ?int $jadwalPaketId = null,
    ) {}

    public function priceChanged(): bool
    {
        return in_array('price_changed', $this->issues, true);
    }

    /** Pesan masalah pertama yang memblokir (null bila tidak ada). */
    public function issueMessage(): ?string
    {
        foreach ($this->issues as $issue) {
            if (isset(self::MESSAGES[$issue])) {
                return self::MESSAGES[$issue];
            }
        }

        return null;
    }

    public static function message(string $issue): ?string
    {
        return self::MESSAGES[$issue] ?? null;
    }
}