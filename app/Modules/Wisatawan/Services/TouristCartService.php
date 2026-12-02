<?php

namespace App\Modules\Wisatawan\Services;

use App\Modules\Wisatawan\Data\TouristCartLine;
use App\Modules\Wisatawan\Data\TouristCartView;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Layanan CRUD dan revalidasi keranjang wisata (destinasi, paket tour, tiket).
 * Mengadaptasi pola modul praktikum: menyimpan identitas + snapshot sementara
 * dengan TTL eksplisit, lalu selalu merevalidasi harga & ketersediaan dari DB/katalog.
 */
class TouristCartService
{
    private const TTL_MINUTES = 120;

    private const MAX_QTY = 20;

    public function cartKey(Request $request): string
    {
        $sessionId = $request->hasSession() ? $request->session()->getId() : '';
        if ($sessionId === '') {
            $sessionId = sha1((string) ($request->user()?->id ?? $request->ip() ?? 'guest'));
        }

        return 'bexplore:wisatawan:cart:' . $sessionId;
    }

    /**
     * CREATE / MERGE: menambah item wisata ke keranjang dan menggabungkan baris
     * jika jenis, item, tanggal keberangkatan, serta catatannya identik.
     */
    public function add(
        Request $request,
        string $itemType,
        int $itemId,
        int $quantity = 1,
        ?string $departureDate = null,
        ?string $note = null
    ): void {
        if (! in_array($itemType, ['ticket', 'package', 'destination'], true)) {
            throw new InvalidArgumentException('Jenis item wisata tidak valid.');
        }

        $quantity = max(1, min($quantity, self::MAX_QTY));
        $item = $this->resolveCatalogItem($itemType, $itemId);

        if (! $item || ! $item['available']) {
            throw new InvalidArgumentException('Item wisata tidak tersedia atau kuota habis.');
        }

        $date = $departureDate ?: now()->addDays(1)->toDateString();
        $cleanNote = $note !== null ? mb_substr(trim(strip_tags($note)), 0, 200) : null;
        if ($cleanNote === '') {
            $cleanNote = null;
        }

        $lineKey = substr(hash('sha256', $itemType . '|' . $itemId . '|' . $date . '|' . ($cleanNote ?? '')), 0, 24);
        $items = $this->loadRawItems($request);
        $existingQty = isset($items[$lineKey]) ? (int) ($items[$lineKey]['quantity'] ?? 0) : 0;

        $items[$lineKey] = [
            'line_key' => $lineKey,
            'item_type' => $itemType,
            'item_id' => $itemId,
            'quantity' => min($existingQty + $quantity, self::MAX_QTY),
            'departure_date' => $date,
            'note' => $cleanNote,
            'price_at_add' => $item['price'],
            'title_at_add' => $item['title'],
            'subtitle_at_add' => $item['subtitle'],
        ];

        $this->persistRawItems($request, $items);
    }

    /**
     * UPDATE: mengubah jumlah item per baris; jika <= 0 maka baris dihapus.
     */
    public function setQuantity(Request $request, string $lineKey, int $quantity): void
    {
        $items = $this->loadRawItems($request);
        if (! isset($items[$lineKey])) {
            return;
        }

        if ($quantity <= 0) {
            unset($items[$lineKey]);
        } else {
            $items[$lineKey]['quantity'] = min($quantity, self::MAX_QTY);
        }

        $this->persistRawItems($request, $items);
    }

    /**
     * DELETE (1 item): menghapus baris keranjang berdasarkan lineKey.
     */
    public function remove(Request $request, string $lineKey): void
    {
        $items = $this->loadRawItems($request);
        if (! isset($items[$lineKey])) {
            return;
        }

        unset($items[$lineKey]);
        $this->persistRawItems($request, $items);
    }

    /**
     * DELETE (all): mengosongkan seluruh isi keranjang untuk sesi aktif.
     */
    public function clear(Request $request): void
    {
        Cache::forget($this->cartKey($request));
    }

    /**
     * READ + REVALIDASI: menyusun TouristCartView dengan harga & status terbaru.
     */
    public function view(Request $request): TouristCartView
    {
        $items = $this->loadRawItems($request);
        if ($items === []) {
            return new TouristCartView([], 0, 0, false);
        }

        $lines = [];
        $subtotal = 0;
        $totalQty = 0;
        $hasBlocking = false;

        foreach ($items as $item) {
            $type = (string) ($item['item_type'] ?? 'destination');
            $id = (int) ($item['item_id'] ?? 0);
            $qty = max(1, min((int) ($item['quantity'] ?? 1), self::MAX_QTY));
            $priceAtAdd = (int) ($item['price_at_add'] ?? 0);

            $current = $this->resolveCatalogItem($type, $id);
            $issues = [];
            $available = true;

            if (! $current || ! $current['available']) {
                $available = false;
                $issues[] = 'unavailable';
                $hasBlocking = true;
            }

            $unitPrice = $current ? $current['price'] : $priceAtAdd;
            if ($current && $priceAtAdd > 0 && $priceAtAdd !== $unitPrice) {
                $issues[] = 'price_changed';
            }

            $lineTotal = $available ? ($unitPrice * $qty) : 0;
            $subtotal += $lineTotal;
            $totalQty += $qty;

            $lines[] = new TouristCartLine(
                lineKey: (string) $item['line_key'],
                itemType: $type,
                itemId: $id,
                title: $current['title'] ?? (string) ($item['title_at_add'] ?? 'Item Wisata'),
                subtitle: $current['subtitle'] ?? (string) ($item['subtitle_at_add'] ?? 'Banyuwangi'),
                departureDate: (string) ($item['departure_date'] ?? now()->addDays(1)->toDateString()),
                quantity: $qty,
                unitPrice: $unitPrice,
                priceAtAdd: $priceAtAdd,
                lineTotal: $lineTotal,
                available: $available,
                issues: $issues,
                note: isset($item['note']) ? (string) $item['note'] : null,
            );
        }

        return new TouristCartView($lines, $subtotal, $totalQty, $hasBlocking);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function loadRawItems(Request $request): array
    {
        $cached = Cache::get($this->cartKey($request), ['items' => []]);
        if (! is_array($cached) || ! isset($cached['items']) || ! is_array($cached['items'])) {
            return [];
        }

        $items = [];
        foreach ($cached['items'] as $row) {
            if (is_array($row) && isset($row['line_key'])) {
                $items[(string) $row['line_key']] = $row;
            }
        }

        return $items;
    }

    /**
     * @param  array<string, array<string, mixed>>  $items
     */
    private function persistRawItems(Request $request, array $items): void
    {
        $key = $this->cartKey($request);
        if ($items === []) {
            Cache::forget($key);
            return;
        }

        Cache::put($key, ['items' => array_values($items)], now()->addMinutes(self::TTL_MINUTES));
    }

    /**
     * @return array{title: string, subtitle: string, price: int, available: bool}|null
     */
    private function resolveCatalogItem(string $itemType, int $itemId): ?array
    {
        $catalog = $this->catalogItems();
        foreach ($catalog[$itemType] ?? [] as $row) {
            if ((int) $row['id'] === $itemId) {
                return [
                    'title' => (string) $row['title'],
                    'subtitle' => (string) $row['subtitle'],
                    'price' => (int) $row['price'],
                    'available' => (bool) $row['available'],
                ];
            }
        }

        if (Schema::hasTable('katalogs')) {
            $dbRow = DB::table('katalogs')->where('id', $itemId)->first();
            if ($dbRow) {
                return [
                    'title' => (string) ($dbRow->nama ?? $dbRow->name ?? 'Item Wisata'),
                    'subtitle' => (string) ($dbRow->lokasi ?? $dbRow->location ?? 'Banyuwangi'),
                    'price' => max(0, (int) ($dbRow->harga ?? $dbRow->price ?? 150000)),
                    'available' => isset($dbRow->is_available) ? (bool) $dbRow->is_available : true,
                ];
            }
        }

        return null;
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public function catalogItems(): array
    {
        return [
            'destination' => [
                [
                    'id' => 1,
                    'title' => 'Djawatan',
                    'subtitle' => 'Benculuk, Banyuwangi',
                    'price' => 150000,
                    'available' => true,
                    'image' => 'https://images.unsplash.com/photo-1511497584788-876760111969?auto=format&fit=crop&w=800&q=80',
                ],
                [
                    'id' => 2,
                    'title' => 'Kawah Ijen',
                    'subtitle' => 'Licin, Banyuwangi',
                    'price' => 350000,
                    'available' => true,
                    'image' => 'https://images.unsplash.com/photo-1506744038136-46273834b3fb?auto=format&fit=crop&w=800&q=80',
                ],
                [
                    'id' => 3,
                    'title' => 'Kali Sawah Adventure',
                    'subtitle' => 'Benculuk, Banyuwangi',
                    'price' => 150000,
                    'available' => true,
                    'image' => 'https://images.unsplash.com/photo-1500530855697-b586d89ba3ee?auto=format&fit=crop&w=800&q=80',
                ],
            ],
            'package' => [
                [
                    'id' => 101,
                    'title' => 'Paket Tour Kawah Ijen & Djawatan',
                    'subtitle' => 'Licin & Benculuk · Pemandu + Transport',
                    'price' => 550000,
                    'available' => true,
                    'facilities' => [
                        'Transportasi antar-jemput (PP) area Banyuwangi',
                        'Tiket masuk Taman Wisata Alam Kawah Ijen & De Djawatan',
                        'Pemandu lokal berlisensi & masker gas respirator',
                        'Headlamp, air mineral, dan dokumentasi foto',
                    ],
                ],
                [
                    'id' => 102,
                    'title' => 'Paket Tour Kali Sawah & Wisata Alam',
                    'subtitle' => 'Benculuk · Paket Harian Banyuwangi',
                    'price' => 320000,
                    'available' => true,
                    'facilities' => [
                        'Mobil ber-AC + BBM & driver lokal',
                        'Tiket masuk Kali Sawah Adventure & wahana sungai',
                        '1x makan siang khas Banyuwangi & air mineral',
                        'Asuransi perjalanan wisata dasar',
                    ],
                ],
            ],
            'ticket' => [
                [
                    'id' => 201,
                    'title' => 'Tiket Transportasi Shuttle Banyuwangi–Ijen',
                    'subtitle' => 'PP · Kursi Terkonfirmasi',
                    'price' => 120000,
                    'available' => true,
                    'facilities' => [
                        'Armada Toyota HiAce ber-AC & kursi reclining',
                        'Bagasi kabin & koper per penumpang',
                        'Penjemputan langsung di stasiun/hotel area kota',
                    ],
                ],
                [
                    'id' => 202,
                    'title' => 'Tiket Masuk & Shuttle Destinasi Banyuwangi',
                    'subtitle' => 'E-Ticket Resmi Wisatawan',
                    'price' => 85000,
                    'available' => true,
                    'facilities' => [
                        'E-Ticket masuk resmi destinasi terverifikasi',
                        'Shuttle antar-jemput titik kumpul Banyuwangi',
                        'Bantuan layanan pelanggan selama jadwal kunjungan',
                    ],
                ],
            ],
        ];
    }
}