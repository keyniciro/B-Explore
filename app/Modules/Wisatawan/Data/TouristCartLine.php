<?php

namespace App\Modules\Wisatawan\Data;

/**
 * Representasi 1 baris item keranjang wisata HASIL REVALIDASI dari database/katalog.
 * Nilai unitPrice dan lineTotal tidak pernah diambil mentah dari browser, melainkan
 * dihitung ulang di server agar manipulasi harga dari sisi klien tidak mempan.
 */
final readonly class TouristCartLine
{
    /**
     * @param  list<string>  $issues  mis. unavailable|price_changed
     */
    public function __construct(
        public string $lineKey,
        public string $itemType,      // destination | package | ticket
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
    ) {}

    public function priceChanged(): bool
    {
        return in_array('price_changed', $this->issues, true);
    }
}