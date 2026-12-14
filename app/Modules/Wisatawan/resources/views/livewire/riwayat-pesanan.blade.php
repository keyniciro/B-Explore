<?php

use App\Models\Pesanan;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Riwayat Pesanan')] class extends Component {
    use WithPagination;

    /** @return LengthAwarePaginator<int, Pesanan> */
    #[Computed]
    public function pesanan(): LengthAwarePaginator
    {
        return Pesanan::where('pengguna_id', Auth::id())
            ->with(['mitraPesanan.mitra', 'mitraPesanan.item'])
            ->latest('id')
            ->paginate(5);
    }
}; ?>

<section class="w-full" wire:poll.15s>
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">Riwayat Pesanan</flux:heading>

    <x-pages::settings.layout heading="Riwayat Pesanan" subheading="Tiket dan paket wisata yang pernah Anda pesan">
        <div class="my-6 space-y-4">
            @forelse ($this->pesanan as $pesanan)
                <div wire:key="pesanan-{{ $pesanan->id }}" class="rounded-xl border border-zinc-200 p-4 dark:border-zinc-700" data-test="riwayat-pesanan">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="text-sm font-bold">{{ $pesanan->nomor_pesanan }}</p>
                            <p class="text-xs text-zinc-500">{{ $pesanan->created_at->format('d/m/Y H:i') }}</p>
                        </div>
                                                @php
                            $warna = match ($pesanan->status) {
                                \App\Models\Pesanan::STATUS_MENUNGGU_PEMBAYARAN => 'bg-amber-100 text-amber-700',
                                \App\Models\Pesanan::STATUS_DIBATALKAN, \App\Models\Pesanan::STATUS_KEDALUWARSA => 'bg-slate-200 text-slate-600',
                                default => 'bg-emerald-100 text-emerald-700',
                            };
                        @endphp
                        <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $warna }}">
                            {{ $pesanan->statusLabel() }}
                        </span>
                    </div>

                    @foreach ($pesanan->mitraPesanan as $bagian)
                        <div wire:key="bagian-{{ $bagian->id }}" class="mt-3 border-t border-zinc-100 pt-3 dark:border-zinc-700">
                            <p class="text-xs font-semibold text-zinc-600 dark:text-zinc-300">{{ $bagian->mitra?->nama ?? 'Mitra' }}</p>

                            <ul class="mt-1 space-y-1.5">
                                @foreach ($bagian->item as $item)
                                    <li wire:key="item-{{ $item->id }}" class="flex items-start justify-between gap-3 text-xs">
                                        <span>
                                            {{ $item->nama_produk_snapshot }}
                                            <span class="text-zinc-500">
                                                · {{ $item->jumlah }}x
                                                @if ($item->tanggal_kunjungan)
                                                    · {{ $item->tanggal_kunjungan->format('d/m/Y') }}
                                                @endif
                                            </span>
                                        </span>
                                        <span class="shrink-0 font-semibold">Rp.{{ number_format($item->subtotal, 0, ',', '.') }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach

                    <div class="mt-3 flex items-center justify-between border-t border-zinc-100 pt-3 text-sm dark:border-zinc-700">
                        <span class="font-semibold">Total</span>
                                                <span class="font-extrabold text-emerald-700">Rp.{{ number_format($pesanan->total_bayar, 0, ',', '.') }}</span>
                    </div>

                    @if ($pesanan->status === \App\Models\Pesanan::STATUS_MENUNGGU_PEMBAYARAN)
                        <a href="{{ route('pesanan.bayar', $pesanan->nomor_pesanan) }}" wire:navigate
                           class="mt-3 block rounded-xl bg-emerald-700 px-4 py-2.5 text-center text-sm font-bold text-white transition hover:bg-emerald-800">
                            Bayar sekarang
                        </a>
                    @endif
                </div>
            @empty
                <p class="text-sm text-zinc-500">Belum ada pesanan.</p>
            @endforelse

            {{ $this->pesanan->links() }}
        </div>
    </x-pages::settings.layout>
</section>