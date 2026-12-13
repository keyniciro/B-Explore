@php
    $menu = [
        ['mitra.dashboard', 'Ringkasan'],
        ['mitra.kelola.paket', 'Paket Wisata'],
        ['mitra.kelola.jadwal', 'Jadwal & Kuota'],
        ['mitra.kelola.tiket', 'Jenis Tiket'],
        ['mitra.destinasi', 'Destinasi'],
        ['mitra.kelola.dompet', 'Saldo & Penarikan'],
    ];
    // Halaman pemanggil mengirim $menuAktif. request()->routeIs() hanya cadangan,
    // karena setelah aksi Livewire (simpan/ubah/hapus) request-nya /livewire/update.
    $menuAktif = $menuAktif ?? null;
@endphp
<div class="mb-6 flex gap-1 overflow-x-auto whitespace-nowrap border-b border-gray-200 text-sm">
    @foreach ($menu as [$rute, $label])
        <a href="{{ route($rute) }}" wire:navigate
           class="px-4 py-2 -mb-px border-b-2 {{ ($menuAktif ?? request()->route()?->getName()) === $rute ? 'border-emerald-700 text-emerald-700 font-medium' : 'border-transparent text-gray-500 hover:text-emerald-700' }}">
            {{ $label }}
        </a>
    @endforeach
</div>