@php
    $menu = [
        ['mitra.dashboard', 'Ringkasan'],
        ['mitra.kelola.paket', 'Paket Wisata'],
        ['mitra.kelola.tiket', 'Jenis Tiket'],
    ];
@endphp
<div class="mb-6 flex gap-1 border-b border-gray-200 text-sm">
    @foreach ($menu as [$rute, $label])
        <a href="{{ route($rute) }}" wire:navigate
           class="px-4 py-2 -mb-px border-b-2 {{ request()->routeIs($rute) ? 'border-emerald-700 text-emerald-700 font-medium' : 'border-transparent text-gray-500 hover:text-emerald-700' }}">
            {{ $label }}
        </a>
    @endforeach
</div>
