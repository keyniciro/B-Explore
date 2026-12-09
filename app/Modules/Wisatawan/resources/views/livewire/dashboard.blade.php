<?php

use App\Models\User;
use App\Modules\Wisatawan\Data\TouristCartView;
use App\Modules\Wisatawan\Services\CheckoutService;
use App\Modules\Wisatawan\Services\TouristCartService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Dashboard')] class extends Component {
    #[Url]
    public string $tab = 'beranda';

    #[Url]
    public string $searchType = 'package';

    #[Url]
    public string $destination = '';

    #[Url]
    public string $departureDate = '';

    #[Url]
    public int $pax = 2;

    public bool $showAllDestinations = false;

    public ?string $cartNotice = null;

    public ?string $cartError = null;

    public function mount(): void
    {
        // Tanggal wajib Y-m-d dan tidak boleh lampau; selain itu default besok.
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->departureDate) || $this->departureDate < now()->toDateString()) {
            $this->departureDate = now()->addDay()->toDateString();
        }

        $this->pax = max(1, min($this->pax, 8));
        
        if (! in_array($this->tab, ['beranda', 'tiket', 'paket', 'destinasi'], true)) {
            $this->tab = 'beranda';
        }

        // Destinasi dari URL yang tidak dikenal -> kembali ke "Semua destinasi".
        $names = array_column($this->catalog['destination'], 'title');
        if ($this->destination !== '' && ! in_array($this->destination, $names, true)) {
            $this->destination = '';
        }
    }

        /** "Let's Search" membuka laman hasil. */
    public function search(): void
    {
        $this->redirect($this->tautan($this->searchType === 'ticket' ? 'tiket' : 'paket'), navigate: true);
    }

    /** Alamat tiap laman; filter yang sedang dipilih ikut dibawa. */
    public function tautan(string $tab, ?string $destination = null): string
    {
        return route('dashboard', array_filter([
            'tab' => $tab === 'beranda' ? null : $tab,
            'destination' => $destination ?? $this->destination,
            'departureDate' => $this->departureDate,
            'pax' => $this->pax,
        ]));
    }

    public function addToCart(string $itemType, int $itemId, int $quantity): void
    {
        $this->resetCartMessages();

        try {
            app(TouristCartService::class)->add(
                $this->me(),
                $itemType,
                $itemId,
                max(1, min($quantity, 20)),
                $this->departureDate, // dibaca dari state server, bukan dari argumen browser
            );
            $this->cartNotice = 'Item ditambahkan ke keranjang.';
        } catch (\InvalidArgumentException $e) {
            $this->cartError = $e->getMessage();
        }

        $this->refreshCart();
    }

    public function updateCartQty(string $lineKey, int $quantity): void
    {
        $this->resetCartMessages();
        app(TouristCartService::class)->setQuantity($this->me(), $lineKey, $quantity);
        $this->refreshCart();
    }

    public function removeCartItem(string $lineKey): void
    {
        $this->resetCartMessages();
        app(TouristCartService::class)->remove($this->me(), $lineKey);
        $this->refreshCart();
    }

    public function clearCart(): void
    {
        $this->resetCartMessages();
        app(TouristCartService::class)->clear($this->me());
        $this->refreshCart();
    }

    /** Checkout: keranjang -> pesanan (langsung dibayar), lalu kembali ke dashboard. */
    public function checkout(): void
    {
        $this->resetCartMessages();

        try {
            $pesanan = app(CheckoutService::class)->checkout($this->me());
        } catch (\InvalidArgumentException $e) {
            $this->cartError = $e->getMessage();
            $this->refreshCart();

            return;
        }

        session()->flash(
            'status',
            "Kumpulan tiket / paket telah dipesan (No. {$pesanan->nomor_pesanan}). Terima kasih! Riwayatnya ada di Profil > Riwayat Pesanan."
        );

        $this->dispatch('cart-updated');
        $this->redirect(route('dashboard'), navigate: true);
    }

    private function me(): User
    {
        return Auth::user();
    }

    private function resetCartMessages(): void
    {
        $this->cartNotice = null;
        $this->cartError = null;
    }

    /** Segarkan panel keranjang + badge di navbar. */
    private function refreshCart(): void
    {
        unset($this->cart);
        $this->dispatch('cart-updated');
    }

    /**
     * Filter murni dari $destination (kosong = semua). Tanpa status tersembunyi,
     * jadi memilih "Semua destinasi" selalu langsung menampilkan semuanya lagi.
     * Etalase destinasi tidak difilter; yang difilter paket & tiket.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    #[Computed]
    public function displayedCatalog(): array
    {
        $catalog = $this->catalog;
        $keyword = mb_strtolower(trim($this->destination));

        if ($keyword === '') {
            return $catalog;
        }

        $filter = static fn (array $items): array => array_values(array_filter(
            $items,
            static fn (array $item): bool => in_array($keyword, array_map('mb_strtolower', $item['destinations'] ?? []), true)
        ));

        return [
            'destination' => $catalog['destination'],
            'package' => $filter($catalog['package']),
            'ticket' => $filter($catalog['ticket']),
        ];
    }

    public function name(): string
    {
        return (string) (Auth::user()?->name ?? 'Wisatawan');
    }

    public function toggleAllDestinations(): void
    {
        $this->showAllDestinations = ! $this->showAllDestinations;
    }

    /** @return array<string, list<array<string, mixed>>> */
    #[Computed]
    public function catalog(): array
    {
        return app(TouristCartService::class)->catalogItems();
    }

    #[Computed]
    public function cart(): TouristCartView
    {
        return app(TouristCartService::class)->view($this->me());
    }
}; ?>

<div id="beranda" class="space-y-8" wire:poll.10s>
    {{-- Sub-navigasi fitur sesuai Beranda.jpg (menyatu dengan layouts::portal tanpa navbar ganda) --}}
    <div class="flex flex-wrap items-center justify-between gap-6 rounded-2xl border border-emerald-950/5 bg-white px-5 py-3.5 shadow-sm">
                <nav class="flex flex-wrap items-center gap-6 md:gap-16 lg:ml-24 text-sm font-medium text-slate-700">
            @foreach (['beranda' => 'Beranda', 'tiket' => 'Tiket', 'paket' => 'Paket Tour', 'destinasi' => 'Destinasi'] as $key => $label)
                <a href="{{ $this->tautan($key) }}" wire:navigate
                class="border-b-2 pb-1 {{ $tab === $key ? 'border-emerald-700 font-semibold text-emerald-700' : 'border-transparent hover:text-emerald-700' }}">{{ $label }}</a>
            @endforeach
            <a href="{{ route('tentang-kami') }}" wire:navigate class="border-b-2 border-transparent pb-1 hover:text-emerald-700">Tentang kami</a>
        </nav>
    </div>

    {{-- Pesan hasil aksi keranjang --}}
    @if ($cartNotice || $cartError)
        <div class="rounded-lg border px-4 py-3 text-sm {{ $cartError ? 'border-rose-200 bg-rose-50 text-rose-700' : 'border-emerald-200 bg-emerald-50 text-emerald-700' }}">
            {{ $cartError ?? $cartNotice }}
        </div>
    @endif

        {{-- Filter ringkas untuk laman Tiket dan Paket Tour --}}
    @if (in_array($tab, ['tiket', 'paket']))
        <div class="flex flex-wrap items-end gap-4 rounded-2xl border border-slate-200/80 bg-white p-4">
            <label class="text-xs font-semibold text-slate-600">Tujuan Destinasi
                <select wire:model.live="destination" class="mt-1.5 block rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
                    <option value="">Semua destinasi</option>
                    @foreach ($this->catalog['destination'] as $opt)
                        <option value="{{ $opt['title'] }}">{{ $opt['title'] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="text-xs font-semibold text-slate-600">Tanggal Berangkat
                <input type="date" wire:model.live="departureDate" class="mt-1.5 block rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm">
            </label>
        </div>
    @endif

    {{-- Hero Section --}}
    <section @if ($tab !== 'beranda') hidden @endif class="relative pb-10">
        <div class="relative h-[330px] w-full overflow-hidden rounded-2xl bg-slate-900">
            <img src="{{ asset('images/bg.jpg') }}"
                 alt="Keindahan alam Banyuwangi"
                 class="absolute inset-0 h-full w-full object-cover">
            <div class="absolute inset-0 bg-gradient-to-r from-black/75 via-black/45 to-black/15"></div>

            <div class="relative z-10 flex h-full flex-col justify-center px-6 pb-10 sm:px-10">
                <h1 class="text-3xl font-extrabold leading-tight text-white sm:text-5xl">
                    Jelajahi Keindahan<br>
                    <span class="text-[#39d96b]">Banyuwangi</span>
                </h1>
                <p class="mt-3 max-w-md text-xs leading-relaxed text-white/90 sm:text-sm">
                    Nikmati liburan dengan pengalaman terbaik melalui pesan tiket yang aman dan terpercaya.
                </p>
            </div>
        </div>

        {{-- Floating Search Box --}}
        <div class="relative z-20 mx-auto -mt-14 max-w-4xl px-4">
            <form wire:submit="search" class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-xl">
                <div class="mb-4 flex flex-wrap items-center gap-3">
                    <button type="button" wire:click="$set('searchType', 'package')"
                            class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-xs font-bold transition {{ $searchType === 'package' ? 'bg-emerald-700 text-white' : 'border border-emerald-700 text-emerald-800 hover:bg-emerald-50' }}">
                        <span>Paket Tour</span>
                    </button>
                    <button type="button" wire:click="$set('searchType', 'ticket')"
                            class="inline-flex items-center gap-2 rounded-lg px-4 py-2 text-xs font-bold transition {{ $searchType === 'ticket' ? 'bg-emerald-700 text-white' : 'border border-emerald-700 text-emerald-800 hover:bg-emerald-50' }}">
                        <span>Tiket Transportasi</span>
                    </button>
                </div>

                <div class="grid grid-cols-1 items-end gap-4 md:grid-cols-4">
                    <div>
                        <label class="block text-xs font-semibold text-slate-600">Tujuan Destinasi</label>
                        <select wire:model.live="destination" class="mt-1.5 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-medium text-slate-800">
                            <option value="">Semua destinasi</option>
                            @foreach ($this->catalog['destination'] as $opt)
                                <option value="{{ $opt['title'] }}">{{ $opt['title'] }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600">Tanggal Berangkat</label>
                        <input type="date" wire:model.live="departureDate"
                               class="mt-1.5 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-medium text-slate-800">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-600">Jumlah Orang</label>
                        <select wire:model.live="pax" class="mt-1.5 w-full rounded-lg border border-slate-200 bg-white px-3 py-2.5 text-sm font-medium text-slate-800">
                            @for ($i = 1; $i <= 8; $i++)
                                <option value="{{ $i }}">{{ $i }} Orang</option>
                            @endfor
                        </select>
                    </div>

                    <button type="submit"
                            class="flex items-center justify-between rounded-xl bg-emerald-700 px-5 py-3 text-left text-xs font-bold text-white transition hover:bg-emerald-800">
                        <span>Let's<br>Search</span>
                        <span class="text-lg">→</span>
                    </button>
                </div>
            </form>
        </div>
    </section>

    {{-- Konten Utama --}}
    <div class="grid grid-cols-1 gap-8 lg:grid-cols-12">
        <div @if (! in_array($tab, ['beranda', 'destinasi'])) hidden @endif class="{{ $tab === 'destinasi' ? 'lg:col-span-12' : 'lg:col-span-8' }}">
            <section @if (! in_array($tab, ['beranda', 'destinasi'])) hidden @endif id="destinasi">
                <p class="text-[11px] font-bold tracking-widest text-emerald-700 uppercase">Destinasi Populer</p>
                <div class="mt-1 flex items-end justify-between gap-4">
                    <h2 class="text-2xl font-extrabold leading-snug text-slate-900">
                        Jangan Lewatkan<br>
                        Wisata Favorit di Banyuwangi
                    </h2>
                        <button type="button" wire:click="toggleAllDestinations" @if ($tab !== 'beranda') hidden @endif
                            class="text-xs font-bold text-emerald-700 hover:underline">
                        {{ $showAllDestinations ? 'Tampilkan ringkas' : 'Lihat semua' }}
                    </button>
                </div>

                <div class="mt-6 grid grid-cols-1 gap-5 sm:grid-cols-3">
                                        @foreach (collect($this->displayedCatalog['destination'])->take($tab === 'destinasi' || $showAllDestinations ? 100 : 3) as $dest)
                        <article wire:key="dest-{{ $dest['id'] }}" x-data="{ open: false }" class="overflow-hidden rounded-xl border border-slate-200/80 bg-white shadow-sm">
                            <img src="{{ $dest['image'] }}" alt="{{ $dest['title'] }}" class="h-36 w-full object-cover">
                            <div class="p-3.5">
                                <h3 class="text-sm font-bold text-slate-900">{{ $dest['title'] }}</h3>
                                <p class="mt-0.5 line-clamp-2 text-[11px] font-medium text-emerald-600">{{ $dest['subtitle'] }}</p>
                                @if (($dest['description'] ?? '') !== '')
                                    <p class="mt-1.5 line-clamp-2 text-[11px] leading-relaxed text-slate-500">{{ $dest['description'] }}</p>
                                @endif

                                <div class="mt-3 flex items-center justify-between gap-1.5">
                                    <div>
                                        @if ($dest['price'] > 0)
                                            <p class="text-[10px] text-slate-400">Tiket mulai dari</p>
                                            <p class="text-xs font-extrabold text-emerald-700">
                                                Rp.{{ number_format($dest['price'], 0, ',', '.') }}
                                            </p>
                                        @else
                                            <p class="text-[11px] text-slate-400">Belum ada tiket</p>
                                        @endif
                                    </div>

                                    <div class="flex items-center gap-1.5">
                                        <button type="button" @click="open = true"
                                                class="rounded-lg border border-slate-300 px-2.5 py-1 text-[11px] font-semibold text-slate-600 transition hover:bg-slate-50">
                                            Lihat detail
                                        </button>
                                        <a href="{{ $this->tautan('tiket', $dest['title']) }}"
                                           wire:navigate
                                           class="rounded-lg border border-emerald-700 px-2.5 py-1 text-[11px] font-semibold text-emerald-700 transition hover:bg-emerald-700 hover:text-white">
                                            Lihat tiket
                                        </a>
                                    </div>
                                </div>
                            </div>

                            {{-- Popup detail: info lengkap tanpa dipotong. Silang / klik luar / Esc hanya menutup, tetap di halaman ini. --}}
                            <div x-show="open"
                                 x-transition.opacity
                                 style="display: none;"
                                 @keydown.escape.window="open = false"
                                 @click.self="open = false"
                                 class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4"
                                 role="dialog" aria-modal="true" aria-label="Detail {{ $dest['title'] }}">
                                <div class="relative max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-2xl bg-white shadow-xl">
                                    <button type="button" @click="open = false" aria-label="Tutup"
                                            class="absolute right-3 top-3 z-10 flex h-8 w-8 items-center justify-center rounded-full bg-white/90 text-slate-700 shadow transition hover:bg-white hover:text-rose-600">
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                            <path d="M18 6 6 18"></path>
                                            <path d="m6 6 12 12"></path>
                                        </svg>
                                    </button>

                                    <img src="{{ $dest['image'] }}" alt="{{ $dest['title'] }}" class="h-56 w-full object-cover">

                                    <div class="p-5">
                                        <h3 class="text-lg font-extrabold text-slate-900">{{ $dest['title'] }}</h3>
                                        <p class="mt-1 text-sm font-medium text-emerald-600">{{ $dest['subtitle'] }}</p>

                                        @if (($dest['description'] ?? '') !== '')
                                            <p class="mt-3 whitespace-pre-line text-sm leading-relaxed text-slate-600">{{ $dest['description'] }}</p>
                                        @endif

                                        <div class="mt-5 flex items-center justify-between gap-3 border-t border-slate-100 pt-4">
                                            <div>
                                                @if ($dest['price'] > 0)
                                                    <p class="text-[11px] text-slate-400">Tiket mulai dari</p>
                                                    <p class="text-base font-extrabold text-emerald-700">
                                                        Rp.{{ number_format($dest['price'], 0, ',', '.') }}
                                                    </p>
                                                @else
                                                    <p class="text-xs text-slate-400">Belum ada tiket</p>
                                                @endif
                                            </div>

                                            <a href="{{ $this->tautan('tiket', $dest['title']) }}"
                                               wire:navigate
                                               @click="open = false"
                                               class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-semibold text-white transition hover:bg-emerald-800">
                                                Lihat tiket
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            </section>

                    </div>

        <section @if ($tab !== 'beranda') hidden @endif class="rounded-2xl border border-emerald-900/10 bg-[#eaf6ef] p-5 lg:col-span-4">
            <p class="text-[10px] font-bold tracking-widest text-emerald-800 uppercase">Kenapa Memilih B-Explore?</p>
            <h2 class="mt-1 text-lg font-extrabold leading-snug text-slate-900">
                Perjalanan wisata menjadi lebih aman dan nyaman.
            </h2>
            <ul class="mt-4 space-y-3 text-xs text-slate-600">
                <li><strong class="block text-slate-900">Pilihan paket lengkap</strong>Tiket, Paket Tour dan Transportasi</li>
                <li><strong class="block text-slate-900">Harga terbaik</strong>Penawaran menarik setiap saat</li>
                <li><strong class="block text-slate-900">Proses pemesanan mudah</strong>Hanya beberapa langkah</li>
                <li><strong class="block text-slate-900">Customer service</strong>Pelayanan 24 jam</li>
            </ul>
        </section>

        <div @if ($tab === 'destinasi') hidden @endif class="min-w-0 space-y-10 lg:col-span-8">

            @if ($destination !== '' && $tab !== 'destinasi')
                <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs text-emerald-800">
                    <span>Menampilkan paket &amp; tiket untuk: <strong>{{ $destination }}</strong></span>
                    <button type="button" wire:click="$set('destination', '')" class="font-bold underline">Tampilkan semua destinasi</button>
                </div>
            @endif

            <section @if (! in_array($tab, ['beranda', 'paket'])) hidden @endif id="paket-tour" class="rounded-2xl border border-slate-200/80 bg-white p-6">
                <h2 class="text-xl font-extrabold text-slate-900">Paket Tour Pilihan</h2>
                <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                    @forelse ($this->displayedCatalog['package'] as $pkg)
                        <div wire:key="pkg-{{ $pkg['id'] }}-{{ $pax }}" class="flex min-w-0 flex-col justify-between rounded-xl border border-slate-200 p-4">
                            <div class="min-w-0">
                                <h3 class="text-sm font-bold text-slate-900">{{ $pkg['title'] }}</h3>
                                <p class="mt-1 text-xs text-slate-500">{{ $pkg['subtitle'] }}</p>

                                @if (! empty($pkg['facilities']))
                                    <div class="mt-3 rounded-lg bg-emerald-50/70 p-2.5">
                                        <p class="text-[11px] font-bold text-emerald-900">Fasilitas Termasuk:</p>
                                        <ul class="mt-1.5 space-y-1 text-[11px] leading-snug text-slate-700">
                                            @foreach ($pkg['facilities'] as $facility)
                                                <li class="flex items-start gap-1.5">
                                                    <span class="shrink-0 font-bold text-emerald-700">✓</span>
                                                    <span>{{ $facility }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            </div>

                            <div x-data="{ qty: {{ $pax }} }" class="mt-4 flex items-center justify-between gap-2 pt-2">
                                <span class="whitespace-nowrap text-sm font-extrabold text-emerald-700">
                                    Rp.{{ number_format($pkg['price'], 0, ',', '.') }}
                                </span>
                                <div class="flex shrink-0 items-center gap-1.5">
                                    <select x-model.number="qty"
                                            aria-label="Jumlah orang"
                                            class="rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs font-semibold text-slate-800">
                                        @for ($i = 1; $i <= 8; $i++)
                                            <option value="{{ $i }}">{{ $i }} Org</option>
                                        @endfor
                                    </select>
                                    <button type="button"
                                            wire:click="addToCart('package', {{ $pkg['id'] }}, qty)"
                                            class="whitespace-nowrap rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800">
                                        + Keranjang
                                    </button>
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="col-span-full rounded-lg bg-slate-50 p-4 text-sm text-slate-500">Belum ada paket tour untuk destinasi ini.</p>
                    @endforelse
                </div>
            </section>

            <section @if (! in_array($tab, ['beranda', 'tiket'])) hidden @endif id="tiket" class="rounded-2xl border border-slate-200/80 bg-white p-6">
                <h2 class="text-xl font-extrabold text-slate-900">Tiket &amp; Transportasi</h2>
                <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2">
                    @forelse ($this->displayedCatalog['ticket'] as $tkt)
                        <div wire:key="tkt-{{ $tkt['id'] }}-{{ $pax }}" class="flex min-w-0 flex-col justify-between rounded-xl border border-slate-200 p-4">
                            <div class="min-w-0">
                                <h3 class="text-sm font-bold text-slate-900">{{ $tkt['title'] }}</h3>
                                <p class="mt-1 text-xs text-slate-500">{{ $tkt['subtitle'] }}</p>

                                @if (! empty($tkt['facilities']))
                                    <div class="mt-3 rounded-lg bg-emerald-50/70 p-2.5">
                                        <p class="text-[11px] font-bold text-emerald-900">Fasilitas Termasuk:</p>
                                        <ul class="mt-1.5 space-y-1 text-[11px] leading-snug text-slate-700">
                                            @foreach ($tkt['facilities'] as $facility)
                                                <li class="flex items-start gap-1.5">
                                                    <span class="shrink-0 font-bold text-emerald-700">✓</span>
                                                    <span>{{ $facility }}</span>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            </div>

                            <div x-data="{ qty: {{ $pax }} }" class="mt-4 flex items-center justify-between gap-2 pt-2">
                                <span class="whitespace-nowrap text-sm font-extrabold text-emerald-700">
                                    Rp.{{ number_format($tkt['price'], 0, ',', '.') }}
                                </span>
                                <div class="flex shrink-0 items-center gap-1.5">
                                    <select x-model.number="qty"
                                            aria-label="Jumlah orang"
                                            class="rounded-lg border border-slate-200 bg-white px-2 py-1.5 text-xs font-semibold text-slate-800">
                                        @for ($i = 1; $i <= 8; $i++)
                                            <option value="{{ $i }}">{{ $i }} Org</option>
                                        @endfor
                                    </select>
                                    <button type="button"
                                            wire:click="addToCart('ticket', {{ $tkt['id'] }}, qty)"
                                            class="whitespace-nowrap rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-800">
                                        + Keranjang
                                    </button>
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="col-span-full rounded-lg bg-slate-50 p-4 text-sm text-slate-500">Belum ada tiket untuk destinasi ini.</p>
                    @endforelse
                </div>
            </section>

            <section @if ($tab !== 'beranda') hidden @endif id="tentang-kami" class="rounded-2xl border border-slate-200/80 bg-white p-6">
                <p class="text-[11px] font-bold tracking-widest text-emerald-700 uppercase">Tentang Kami</p>
                <h2 class="mt-1 text-xl font-extrabold text-slate-900">B-Explore Banyuwangi</h2>
                <p class="mt-2 text-sm leading-relaxed text-slate-600">
                    B-Explore menghubungkan wisatawan dengan destinasi, paket tour, dan layanan transportasi terverifikasi di Banyuwangi melalui alur pemesanan yang transparan, aman, dan terintegrasi.
                </p>
                <a href="{{ route('tentang-kami') }}" class="mt-3 inline-block text-xs font-bold text-emerald-700 hover:underline">Selengkapnya tentang kami →</a>
                <div class="mt-4">
                    <a href="{{ route('profile.edit') }}" title="Profil" aria-label="Profil" class="inline-flex items-center justify-center rounded-full p-1.5 text-slate-700 hover:bg-emerald-50 hover:text-emerald-700">
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                    </a>
                </div>
            </section>
        </div>

                <div @if ($tab === 'destinasi') hidden @endif class="lg:col-span-4">
            <div class="lg:sticky lg:top-6 lg:max-h-[calc(100vh-3rem)] lg:overflow-y-auto">
                @include('wisatawan::partials.cart-panel', ['cart' => $this->cart])
            </div>
        </div>
    </div>

    <div @if ($tab !== 'beranda') hidden @endif>
    {{-- Pintu ke portal mitra (ikut ter-update lewat polling dashboard, tanpa refresh) --}}
    @php
        $akun = auth()->user();
        $statusMitra = $akun?->role === User::ROLE_MITRA ? $akun->mitra?->status : null;
    @endphp

    @if ($akun?->hasRole(User::ROLE_MITRA))
        <div wire:key="mitra-aktif" class="rounded-xl border border-emerald-200 bg-emerald-50 p-6">
            <h2 class="font-semibold text-emerald-900">{{ $akun->mitra->nama }}</h2>
            <p class="mt-1 text-sm text-emerald-800/80">
                Anda juga terdaftar sebagai mitra. Kelola tiket dan destinasi Anda di portal mitra.
            </p>
            <a href="{{ route('mitra.dashboard') }}"
               class="mt-4 inline-block rounded-lg bg-emerald-700 px-5 py-2.5 text-sm font-medium text-white transition hover:bg-emerald-800"
               data-test="kelola-mitra-button">
                Kelola Mitra
            </a>
        </div>
    @elseif ($statusMitra === \App\Models\Mitra::STATUS_PENDING)
        <div wire:key="mitra-pending" class="rounded-xl border border-amber-200 bg-amber-50 p-6 text-sm text-amber-900" data-test="mitra-pending-notice">
            <h2 class="font-semibold">{{ $akun->mitra->nama }}: menunggu verifikasi admin</h2>
            <p class="mt-1">
                Pendaftaran mitra Anda sudah terkirim. Tombol <strong>Kelola Mitra</strong> akan muncul otomatis di sini setelah admin menyetujui, tanpa perlu refresh. Sementara itu akun ini tetap bisa dipakai belanja seperti biasa.
            </p>
        </div>
    @elseif ($statusMitra === \App\Models\Mitra::STATUS_DITOLAK)
        <div wire:key="mitra-ditolak" class="rounded-xl border border-rose-200 bg-rose-50 p-6 text-sm text-rose-900" data-test="mitra-ditolak-notice">
            <h2 class="font-semibold">Pengajuan mitra {{ $akun->mitra->nama }} ditolak</h2>
            <p class="mt-1">Alasan: {{ $akun->mitra->alasan_penolakan ?: 'Tidak ada alasan yang dicantumkan.' }}</p>
        </div>
    @elseif ($statusMitra !== null)
        <div wire:key="mitra-nonaktif" class="rounded-xl border border-amber-200 bg-amber-50 p-6 text-sm text-amber-900" data-test="mitra-nonaktif-notice">
            Mitra Anda sedang dinonaktifkan. Anda tetap bisa memakai akun ini sebagai wisatawan; hubungi admin untuk mengaktifkannya kembali.
        </div>
    @else
        <div wire:key="mitra-daftar" class="rounded-xl border border-emerald-200 bg-emerald-50 p-6">
            <h2 class="font-semibold text-emerald-900">Punya usaha wisata?</h2>
            <p class="mt-1 text-sm text-emerald-800/80">
                Daftarkan usaha Anda sebagai mitra untuk menjual tiket dan paket wisata. Akun ini tetap bisa dipakai belanja seperti biasa.
            </p>

            <div class="mt-4 flex flex-col gap-3 sm:flex-row">
                <a href="{{ route('mitra.daftar') }}"
                   class="rounded-lg bg-emerald-700 px-5 py-2.5 text-center text-sm font-medium text-white transition hover:bg-emerald-800"
                   data-test="daftar-mitra-link">
                    Daftar Mitra
                </a>

                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <input type="hidden" name="portal" value="mitra">
                    <button type="submit"
                        class="w-full cursor-pointer rounded-lg border border-emerald-300 bg-white px-5 py-2.5 text-sm font-medium text-emerald-700 transition hover:bg-emerald-100 sm:w-auto"
                        data-test="login-mitra-button">
                        Login Mitra
                    </button>
                </form>
            </div>
        </div>
    @endif
    </div>
</div>