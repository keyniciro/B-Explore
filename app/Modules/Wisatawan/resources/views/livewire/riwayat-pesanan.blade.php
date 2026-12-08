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
                        <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-semibold text-emerald-700">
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
                </div>
            @empty
                <p class="text-sm text-zinc-500">Belum ada pesanan.</p>
            @endforelse

            {{ $this->pesanan->links() }}
        </div>
    </x-pages::settings.layout>
</section>