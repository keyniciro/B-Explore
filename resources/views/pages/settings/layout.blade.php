@php
    $menu = ['profile.edit' => 'Profil'];

    if (auth()->user()?->hasRole(\App\Models\User::ROLE_WISATAWAN)) {
        $menu['pesanan.riwayat'] = 'Riwayat Pesanan';
    }

    $menu['security.edit'] = 'Keamanan';
@endphp

<nav class="flex flex-wrap items-center gap-8 rounded-2xl border border-emerald-950/5 bg-white px-6 py-3.5 text-sm font-medium text-slate-700 shadow-sm">
    @foreach ($menu as $route => $label)
        <a href="{{ route($route) }}" wire:navigate
           wire:current="!border-emerald-700 !text-emerald-700 font-semibold"
           class="border-b-2 border-transparent pb-1 hover:text-emerald-700">{{ $label }}</a>
    @endforeach
</nav>

<div class="mt-6 grid gap-6 rounded-2xl border border-slate-200/80 bg-white p-6 md:grid-cols-3">
    <div>
        <h2 class="text-base font-extrabold text-slate-900">{{ $heading ?? '' }}</h2>
        <p class="mt-1 text-sm leading-relaxed text-slate-500">{{ $subheading ?? '' }}</p>
    </div>

    <div class="min-w-0 md:col-span-2 [&>*:first-child]:mt-0">
        {{ $slot }}
    </div>
</div>