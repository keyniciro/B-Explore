<section id="keranjang" class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
    <div class="flex items-center justify-between gap-2">
        <h2 class="text-base font-extrabold text-slate-900">Keranjang Wisata</h2>
        @if ($cart->lines !== [])
            <button type="button"
                    wire:click="clearCart"
                    class="text-xs font-semibold text-slate-500 transition hover:text-rose-600">
                Kosongkan
            </button>
        @endif
    </div>

    @if ($cart->lines === [])
        <p class="mt-3 text-xs text-slate-500">
            Keranjang masih kosong. Pilih jumlah orang lalu klik tambah pada paket tour atau tiket.
        </p>
    @else
        <div class="mt-4 space-y-3">
            @foreach ($cart->lines as $line)
                <div class="rounded-xl border border-slate-200 p-3">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p class="truncate text-xs font-bold text-slate-900">{{ $line->title }}</p>
                            <p class="text-[11px] text-slate-500">{{ $line->subtitle }} · Tgl {{ $line->departureDate }}</p>
                        </div>
                        <button type="button"
                                wire:click="removeCartItem('{{ $line->lineKey }}')"
                                class="shrink-0 text-xs font-semibold text-rose-600 hover:underline">
                            Hapus
                        </button>
                    </div>

                    @if (in_array('price_changed', $line->issues, true))
                        <p class="mt-1.5 text-[11px] font-medium text-amber-700">
                            Harga diperbarui dari Rp.{{ number_format($line->priceAtAdd, 0, ',', '.') }} ke Rp.{{ number_format($line->unitPrice, 0, ',', '.') }}.
                        </p>
                    @endif

                    @if (! $line->available)
                        <p class="mt-1.5 text-[11px] font-semibold text-rose-600">
                            {{ $line->issueMessage() ?? 'Item tidak dapat dipesan.' }}
                        </p>
                    @endif

                    <div class="mt-3 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5">
                            <button type="button"
                                    wire:click="updateCartQty('{{ $line->lineKey }}', {{ $line->quantity - 1 }})"
                                    class="flex h-6 w-6 items-center justify-center rounded border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-50">
                                -
                            </button>
                            <span class="min-w-[2rem] text-center text-xs font-bold text-slate-800">
                                {{ $line->quantity }}
                            </span>
                            <button type="button"
                                    wire:click="updateCartQty('{{ $line->lineKey }}', {{ $line->quantity + 1 }})"
                                    class="flex h-6 w-6 items-center justify-center rounded border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-50">
                                +
                            </button>
                        </div>

                        <span class="text-xs font-extrabold text-emerald-700">
                            Rp.{{ number_format($line->lineTotal, 0, ',', '.') }}
                        </span>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-4 border-t border-slate-200 pt-3">
            <div class="flex items-center justify-between text-xs">
                <span class="font-semibold text-slate-600">Subtotal ({{ $cart->totalQuantity }} item)</span>
                <span class="text-sm font-extrabold text-slate-900">
                    Rp.{{ number_format($cart->subtotal, 0, ',', '.') }}
                </span>
            </div>

            @php
                $hasBlockingItem = collect($cart->lines)->contains(fn ($line) => ! $line->available);
            @endphp

            <button type="button"
                    wire:click="checkout"
                    wire:loading.attr="disabled"
                    wire:target="checkout"
                    @if ($hasBlockingItem) disabled @endif
                    class="mt-3 w-full rounded-xl bg-emerald-700 px-4 py-2.5 text-xs font-bold text-white transition hover:bg-emerald-800 disabled:cursor-not-allowed disabled:bg-slate-300">
                <span wire:loading.remove wire:target="checkout">Checkout</span>
                <span wire:loading wire:target="checkout">Memproses...</span>
            </button>
        </div>
    @endif
</section>