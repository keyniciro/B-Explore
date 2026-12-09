<?php

namespace App\Modules\Wisatawan\Services;

use App\Models\Destinasi;
use App\Models\JadwalPaket;
use App\Models\JenisTiket;
use App\Models\KeranjangItem;
use App\Models\Mitra;
use App\Models\PaketWisata;
use App\Models\User;
use App\Modules\Wisatawan\Data\TouristCartLine;
use App\Modules\Wisatawan\Data\TouristCartView;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Keranjang wisata per pengguna (tabel keranjang_item): hanya tiket dan paket.
 * Harga, ketersediaan, tanggal, dan kuota SELALU direvalidasi dari database
 * setiap kali keranjang dibaca; snapshot di baris keranjang hanya untuk deteksi
 * perubahan harga dan fallback nama.
 */
class TouristCartService
{
    private const MAX_QTY = 20;

    /** Kunci jenis item di UI -> nilai kolom jenis_produk. */
    private const JENIS = [
        'ticket' => KeranjangItem::JENIS_TIKET,
        'package' => KeranjangItem::JENIS_PAKET,
    ];

    /** Jumlah item (untuk badge navbar). */
    public function count(User $user): int
    {
        return (int) KeranjangItem::where('pengguna_id', $user->id)->sum('jumlah');
    }

    /**
     * CREATE / MERGE: produk + tanggal yang sama digabung jadi satu baris.
     *
     * @throws InvalidArgumentException bila item tidak boleh dipesan (pesan siap tampil)
     */
    public function add(User $user, string $itemType, int $itemId, int $quantity = 1, ?string $departureDate = null): void
    {
        $jenis = self::JENIS[$itemType] ?? throw new InvalidArgumentException('Jenis item tidak valid.');
        $quantity = max(1, min($quantity, self::MAX_QTY));
        $tanggal = $this->normalizeDate($departureDate);

        $product = $jenis === KeranjangItem::JENIS_TIKET
            ? JenisTiket::with('mitra')->find($itemId)
            : PaketWisata::with('mitra')->find($itemId);

        $existing = KeranjangItem::where([
            'pengguna_id' => $user->id,
            'jenis_produk' => $jenis,
            'produk_id' => $itemId,
            'tanggal' => $tanggal,
        ])->first();

        $newQty = min(($existing?->jumlah ?? 0) + $quantity, self::MAX_QTY);

        $issues = $this->evaluate($user, $product, $jenis, $tanggal, $newQty)['issues'];
        if ($issues !== []) {
            throw new InvalidArgumentException(TouristCartLine::message($issues[0]) ?? 'Item tidak dapat ditambahkan.');
        }

        KeranjangItem::updateOrCreate(
            [
                'pengguna_id' => $user->id,
                'jenis_produk' => $jenis,
                'produk_id' => $itemId,
                'tanggal' => $tanggal,
            ],
            [
                'jumlah' => $newQty,
                'harga_saat_ditambah' => (int) $product->harga,
                'nama_saat_ditambah' => mb_substr((string) $product->nama, 0, 150),
            ],
        );
    }

    /** UPDATE: ubah jumlah per baris; jika <= 0 baris dihapus. */
    public function setQuantity(User $user, string $lineKey, int $quantity): void
    {
        $row = KeranjangItem::where('pengguna_id', $user->id)->whereKey((int) $lineKey)->first();
        if ($row === null) {
            return;
        }

        if ($quantity <= 0) {
            $row->delete();

            return;
        }

        $row->update(['jumlah' => min($quantity, self::MAX_QTY)]);
    }

    /** DELETE (1 baris). */
    public function remove(User $user, string $lineKey): void
    {
        KeranjangItem::where('pengguna_id', $user->id)->whereKey((int) $lineKey)->delete();
    }

    /** DELETE (semua). */
    public function clear(User $user): void
    {
        KeranjangItem::where('pengguna_id', $user->id)->delete();
    }

    /** READ + REVALIDASI: harga & status terbaru dari database. */
    public function view(User $user): TouristCartView
    {
        $rows = KeranjangItem::where('pengguna_id', $user->id)->orderBy('id')->get();
        if ($rows->isEmpty()) {
            return new TouristCartView([], 0, 0, false);
        }

        $tiket = JenisTiket::with(['mitra', 'destinasi'])
            ->whereIn('id', $rows->where('jenis_produk', KeranjangItem::JENIS_TIKET)->pluck('produk_id'))
            ->get()->keyBy('id');

        $paket = PaketWisata::with(['mitra', 'destinasi'])
            ->whereIn('id', $rows->where('jenis_produk', KeranjangItem::JENIS_PAKET)->pluck('produk_id'))
            ->get()->keyBy('id');

        $lines = [];
        $subtotal = 0;
        $totalQty = 0;
        $hasBlocking = false;

        foreach ($rows as $row) {
            $isTiket = $row->jenis_produk === KeranjangItem::JENIS_TIKET;
            $product = $isTiket ? $tiket->get($row->produk_id) : $paket->get($row->produk_id);
            $tanggal = $row->tanggal->toDateString();

            $result = $this->evaluate($user, $product, $row->jenis_produk, $tanggal, $row->jumlah);
            $issues = $result['issues'];
            $available = $issues === [];

            $unitPrice = $product !== null ? (int) $product->harga : $row->harga_saat_ditambah;
            if ($product !== null && $row->harga_saat_ditambah > 0 && $row->harga_saat_ditambah !== $unitPrice) {
                $issues[] = 'price_changed'; // tidak memblokir: harga terbaru dipakai
            }

            $lineTotal = $available ? $unitPrice * $row->jumlah : 0;
            $subtotal += $lineTotal;
            $totalQty += $row->jumlah;
            $hasBlocking = $hasBlocking || ! $available;

            $lines[] = new TouristCartLine(
                lineKey: (string) $row->id,
                itemType: $isTiket ? 'ticket' : 'package',
                itemId: $row->produk_id,
                title: $product?->nama ?? $row->nama_saat_ditambah,
                subtitle: $this->subtitleFor($product),
                departureDate: $tanggal,
                quantity: $row->jumlah,
                unitPrice: $unitPrice,
                priceAtAdd: $row->harga_saat_ditambah,
                lineTotal: $lineTotal,
                available: $available,
                issues: $issues,
                note: null,
                tenantId: (int) ($product?->tenant_id ?? 0),
                jadwalPaketId: $result['jadwalId'],
            );
        }

        return new TouristCartView($lines, $subtotal, $totalQty, $hasBlocking);
    }

    /**
     * Katalog untuk dashboard (bentuk array sama seperti versi dummy lama):
     * hanya item aktif milik mitra yang berstatus aktif.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    public function catalogItems(): array
    {
        $mitraAktif = fn ($q) => $q->where('status', Mitra::STATUS_AKTIF);
        $placeholder = asset('images/bg.jpg');

        $tiket = JenisTiket::aktif()->whereHas('mitra', $mitraAktif)
            ->with(['mitra', 'destinasi'])->orderBy('nama')->get();

        $paket = PaketWisata::aktif()->whereHas('mitra', $mitraAktif)
            ->with(['mitra', 'destinasi'])->orderBy('nama')->get();

        $destinasi = Destinasi::aktif()
            ->with([
                'gambar',
                'tiket' => fn ($q) => $q->aktif()->whereHas('mitra', $mitraAktif),
            ])
            ->orderBy('nama')->get();

        return [
            'destination' => $destinasi->map(fn (Destinasi $d): array => [
                'id' => $d->id,
                'title' => $d->nama,
                'subtitle' => (string) ($d->alamat ?: 'Banyuwangi'),
                'price' => (int) ($d->tiket->min('harga') ?? 0),
                'available' => true,
                'image' => $d->sampulUrl() ?? $placeholder,
                'description' => (string) ($d->deskripsi ?? ''),
            ])->all(),

            'package' => $paket->map(fn (PaketWisata $p): array => [
                'id' => $p->id,
                'title' => $p->nama,
                'subtitle' => $this->subtitleFor($p),
                'destinations' => $p->destinasi->pluck('nama')->all(),
                'price' => (int) $p->harga,
                'available' => true,
                'facilities' => $p->fasilitas(),
            ])->all(),

            'ticket' => $tiket->map(fn (JenisTiket $t): array => [
                'id' => $t->id,
                'title' => $t->nama,
                'subtitle' => $this->subtitleFor($t),
                'destinations' => array_values(array_filter([(string) ($t->destinasi?->nama ?? '')])),
                'price' => (int) $t->harga,
                'available' => true,
                'facilities' => $t->fasilitas(),
            ])->all(),
        ];
    }

    /**
     * Aturan tunggal "boleh dipesan atau tidak" (dipakai add() dan view()).
     *
     * @return array{issues: list<string>, jadwalId: int|null}
     */
    private function evaluate(User $user, JenisTiket|PaketWisata|null $product, string $jenis, string $tanggal, int $qty): array
    {
        $ok = ['issues' => [], 'jadwalId' => null];

        if ($product === null || $product->status !== 'aktif' || $product->mitra?->status !== Mitra::STATUS_AKTIF) {
            return ['issues' => ['unavailable'], 'jadwalId' => null];
        }

        // Seperti Shopee: penjual tidak boleh membeli produknya sendiri.
        if ($user->tenant_id !== null && (int) $user->tenant_id === (int) $product->tenant_id) {
            return ['issues' => ['own_product'], 'jadwalId' => null];
        }

        if ($tanggal < now()->toDateString()) {
            return ['issues' => ['date_invalid'], 'jadwalId' => null];
        }

        if ($product instanceof JenisTiket) {
            if (! $product->berlakuPada($tanggal)) {
                return ['issues' => ['date_invalid'], 'jadwalId' => null];
            }

            if ($product->kuota_harian !== null && $qty > $product->kuota_harian - $this->ticketSold($product->id, $tanggal)) {
                return ['issues' => ['quota'], 'jadwalId' => null];
            }

            return $ok;
        }

        // Paket
        $min = max(1, (int) $product->min_peserta);
        if ($qty < $min || ($product->maks_peserta !== null && $qty > $product->maks_peserta)) {
            return ['issues' => ['participants'], 'jadwalId' => null];
        }

        // Paket yang belum punya jadwal sama sekali tidak dibatasi kuota.
        if (! JadwalPaket::where('paket_id', $product->id)->exists()) {
            return $ok;
        }

        $jadwal = JadwalPaket::where('paket_id', $product->id)->where('tanggal_berangkat', $tanggal)->first();
        if ($jadwal === null || $jadwal->status !== JadwalPaket::STATUS_DIBUKA || $jadwal->sisaKuota() < $qty) {
            return ['issues' => ['quota'], 'jadwalId' => null];
        }

        return ['issues' => [], 'jadwalId' => $jadwal->id];
    }

    /** Jumlah tiket yang sudah terjual (pesanan aktif) untuk satu tanggal kunjungan. */
    private function ticketSold(int $ticketId, string $tanggal): int
    {
        return (int) DB::table('item_pesanan')
            ->join('pesanan_mitra', 'pesanan_mitra.id', '=', 'item_pesanan.pesanan_mitra_id')
            ->join('pesanan', 'pesanan.id', '=', 'pesanan_mitra.pesanan_id')
            ->where('item_pesanan.jenis_tiket_id', $ticketId)
            ->where('item_pesanan.tanggal_kunjungan', $tanggal)
            ->whereNotIn('pesanan.status', ['dibatalkan', 'kedaluwarsa'])
            ->sum('item_pesanan.jumlah');
    }

    private function subtitleFor(JenisTiket|PaketWisata|null $product): string
    {
        if ($product === null) {
            return 'Banyuwangi';
        }

        $lokasi = $product instanceof JenisTiket
            ? (string) ($product->destinasi?->nama ?? '')
            : $product->destinasi->pluck('nama')->join(' & ');

        return implode(' · ', array_filter([$lokasi, (string) ($product->mitra?->nama ?? '')]));
    }

    /** Tanggal wajib Y-m-d yang valid; kosong = besok. */
    private function normalizeDate(?string $value): string
    {
        $value = $value ?: now()->addDay()->toDateString();

        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            throw new InvalidArgumentException((string) TouristCartLine::message('date_invalid'));
        }

        return $value;
    }
}