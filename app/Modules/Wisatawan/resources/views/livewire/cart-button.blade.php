<?php

use App\Modules\Wisatawan\Services\TouristCartService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component {
    /** true saat user sedang berada di halaman keranjang (dikirim dari layout). */
    public bool $active = false;

    /** Dipancarkan setiap kali isi keranjang berubah. */
    #[On('cart-updated')]
    public function refresh(): void
    {
        unset($this->count);
    }

    #[Computed]
    public function count(): int
    {
        $user = Auth::user();

        return $user ? app(TouristCartService::class)->count($user) : 0;
    }
}; ?>

<a href="{{ route('keranjang') }}"
   wire:navigate
   wire:poll.10s
   title="Keranjang"
   aria-label="Keranjang"
   @if ($active) aria-current="page" @endif
   class="inline-flex items-center gap-2 rounded-full border px-3 py-1 text-xs font-bold transition {{ $active ? 'border-emerald-700 bg-emerald-700 text-white shadow-sm hover:bg-emerald-800' : 'border-emerald-700/25 bg-emerald-50 text-emerald-800 hover:bg-emerald-100' }}"
   data-test="cart-button">
    <svg class="h-4 w-4 {{ $active ? 'text-white' : 'text-emerald-700' }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <circle cx="9" cy="21" r="1"></circle>
        <circle cx="20" cy="21" r="1"></circle>
        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
    </svg>
    <span>Keranjang</span>
    <span class="rounded-full px-2 py-0.5 text-[11px] {{ $active ? 'bg-white text-emerald-800' : 'bg-emerald-700 text-white' }}">{{ $this->count }}</span>
</a>