<?php

use App\Models\User;
use App\Modules\Wisatawan\Data\TouristCartView;
use App\Modules\Wisatawan\Services\CheckoutService;
use App\Modules\Wisatawan\Services\TouristCartService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Keranjang')] class extends Component {
    public ?string $cartError = null;

    public function updateCartQty(string $lineKey, int $quantity): void
    {
        $this->cartError = null;
        app(TouristCartService::class)->setQuantity($this->me(), $lineKey, $quantity);
        $this->refreshCart();
    }

    public function removeCartItem(string $lineKey): void
    {
        $this->cartError = null;
        app(TouristCartService::class)->remove($this->me(), $lineKey);
        $this->refreshCart();
    }

    public function clearCart(): void
    {
        $this->cartError = null;
        app(TouristCartService::class)->clear($this->me());
        $this->refreshCart();
    }

    /** Checkout: keranjang -> pesanan. Setelahnya tetap di halaman keranjang (kosong). */
    public function checkout(): void
    {
        $this->cartError = null;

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
        $this->redirect(route('keranjang'), navigate: true);
    }

    private function me(): User
    {
        return Auth::user();
    }

    /** Segarkan daftar keranjang + badge di bar atas. */
    private function refreshCart(): void
    {
        unset($this->cart);
        $this->dispatch('cart-updated');
    }

    #[Computed]
    public function cart(): TouristCartView
    {
        return app(TouristCartService::class)->view($this->me());
    }
}; ?>

@php
    $cart = $this->cart;
    $hasBlockingItem = collect($cart->lines)->contains(fn ($line) => ! $line->available);
@endphp

<div class="space-y-6" wire:poll.10s>
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-[11px] font-bold tracking-widest text-emerald-700 uppercase">Keranjang</p>
            <h1 class="mt-1 text-2xl font-extrabold text-slate-900">Keranjang Wisata</h1>
        </div>
        <a href="{{ route('dashboard') }}" wire:navigate class="text-sm font-medium text-emerald-700 hover:underline">← Lanjut belanja</a>
    </div>

    @if ($cartError)
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
            {{ $cartError }}
        </div>
    @endif

    @if ($cart->lines === [])
        <section class="rounded-2xl border border-slate-200/80 bg-white p-10 text-center shadow-sm">
            <h2 class="text-lg font-extrabold text-slate-900">Keranjang masih kosong</h2>
            <p class="mt-2 text-sm text-slate-500">
                Pilih jumlah orang lalu tambahkan paket tour atau tiket dari beranda.
            </p>
            <a href="{{ route('dashboard') }}" wire:navigate
               class="mt-5 inline-block rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-emerald-800">
                Jelajahi paket &amp; tiket
            </a>
        </section>
    @else
        <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
            {{-- Daftar item --}}
            <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm lg:col-span-8">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-base font-extrabold text-slate-900">{{ $cart->totalQuantity }} item di keranjang</h2>
                    <button type="button"
                            wire:click="clearCart"
                            class="text-xs font-semibold text-slate-500 transition hover:text-rose-600">
                        Kosongkan
                    </button>
                </div>

                <div class="mt-4 space-y-3">
                    @foreach ($cart->lines as $line)
                        <div wire:key="line-{{ $line->lineKey }}" class="rounded-xl border border-slate-200 p-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-slate-900">{{ $line->title }}</p>
                                    <p class="mt-0.5 text-xs text-slate-500">{{ $line->subtitle }} · Tgl {{ $line->departureDate }}</p>
                                </div>
                                <button type="button"
                                        wire:click="removeCartItem('{{ $line->lineKey }}')"
                                        class="shrink-0 text-xs font-semibold text-rose-600 hover:underline">
                                    Hapus
                                </button>
                            </div>

                            @if (in_array('price_changed', $line->issues, true))
                                <p class="mt-2 text-xs font-medium text-amber-700">
                                    Harga diperbarui dari Rp.{{ number_format($line->priceAtAdd, 0, ',', '.') }} ke Rp.{{ number_format($line->unitPrice, 0, ',', '.') }}.
                                </p>
                            @endif

                            @if (! $line->available)
                                <p class="mt-2 text-xs font-semibold text-rose-600">
                                    {{ $line->issueMessage() ?? 'Item tidak dapat dipesan.' }}
                                </p>
                            @endif

                            <div class="mt-4 flex items-center justify-between gap-2">
                                <div class="flex items-center gap-2">
                                    <button type="button"
                                            wire:click="updateCartQty('{{ $line->lineKey }}', {{ $line->quantity - 1 }})"
                                            class="flex h-7 w-7 items-center justify-center rounded border border-slate-200 text-sm font-bold text-slate-700 hover:bg-slate-50">
                                        -
                                    </button>
                                    <span class="min-w-[2rem] text-center text-sm font-bold text-slate-800">{{ $line->quantity }}</span>
                                    <button type="button"
                                            wire:click="updateCartQty('{{ $line->lineKey }}', {{ $line->quantity + 1 }})"
                                            class="flex h-7 w-7 items-center justify-center rounded border border-slate-200 text-sm font-bold text-slate-700 hover:bg-slate-50">
                                        +
                                    </button>
                                </div>

                                <span class="text-sm font-extrabold text-emerald-700">
                                    Rp.{{ number_format($line->lineTotal, 0, ',', '.') }}
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Ringkasan + checkout --}}
            <aside class="h-fit rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm lg:sticky lg:top-6 lg:col-span-4">
                <h2 class="text-base font-extrabold text-slate-900">Ringkasan</h2>

                <div class="mt-4 flex items-center justify-between text-sm">
                    <span class="font-semibold text-slate-600">Subtotal ({{ $cart->totalQuantity }} item)</span>
                    <span class="text-base font-extrabold text-slate-900">
                        Rp.{{ number_format($cart->subtotal, 0, ',', '.') }}
                    </span>
                </div>

                <button type="button"
                        wire:click="checkout"
                        wire:loading.attr="disabled"
                        wire:target="checkout"
                        @if ($hasBlockingItem) disabled @endif
                        class="mt-4 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white transition hover:bg-emerald-800 disabled:cursor-not-allowed disabled:bg-slate-300">
                    <span wire:loading.remove wire:target="checkout">Checkout</span>
                    <span wire:loading wire:target="checkout">Memproses...</span>
                </button>

                @if ($hasBlockingItem)
                    <p class="mt-2 text-xs text-rose-600">Hapus item yang tidak tersedia untuk melanjutkan checkout.</p>
                @endif
            </aside>
        </div>
    @endif
</div>