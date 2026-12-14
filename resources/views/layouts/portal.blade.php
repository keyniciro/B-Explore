@props(['title' => null])
@php
    $user = auth()->user();
    $adalahMitra = $user?->hasRole(\App\Models\User::ROLE_MITRA) ?? false;
    $adalahAdmin = $user?->role === \App\Models\User::ROLE_ADMIN;
    // Badge jumlah penarikan dana yang menunggu persetujuan (hanya dihitung untuk admin).
    $pencairanMenunggu = $adalahAdmin
        ? \App\Models\PencairanDana::query()->where('status', \App\Models\PencairanDana::STATUS_DIAJUKAN)->count()
        : 0;
    // Foto profil mitra = foto destinasi yang diunggah saat mendaftar (kolom mitra.logo).
    $fotoMitra = $user?->role === \App\Models\User::ROLE_MITRA && $user->mitra?->logo
        ? \Illuminate\Support\Facades\Storage::disk('public')->url($user->mitra->logo)
        : null;
    // Badge peran: "mitra" hanya setelah disetujui admin.
    $labelPeran = $adalahAdmin ? 'admin' : ($adalahMitra ? 'mitra' : 'wisatawan');
    // Asal logout menentukan tujuan setelahnya: admin -> /admin/login, mitra -> /mitra/login, lainnya -> beranda.
    $portal = match (true) {
        request()->is('admin', 'admin/*') => 'admin',
        request()->is('mitra/*') && ! request()->routeIs('mitra.daftar') => 'mitra',
        default => 'wisatawan',
    };
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>{{ filled($title) ? $title.' - ' : '' }}B-Explore</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>localStorage.setItem('flux.appearance', 'light')</script>
    @fluxAppearance
</head>
<body class="bg-gray-50 font-sans min-h-screen text-gray-800">
    <nav class="bg-white border-b border-gray-200">
        <div class="max-w-5xl mx-auto px-6 py-4 flex items-center justify-between gap-4">
            <a href="{{ $user?->homeUrl() ?? route('home') }}" class="text-xl italic font-bold text-emerald-700">B-Explore</a>

            <div class="flex items-center gap-4">
                @if ($adalahAdmin)
                    @php
                        $dashAdminAktif = request()->routeIs('admin.dashboard');
                        $verifAdminAktif = request()->routeIs('admin.verifikasi-mitra*');
                        $pencairanAdminAktif = request()->routeIs('admin.pencairan-dana*');
                    @endphp
                    <a href="{{ route('admin.dashboard') }}"
                    @if ($dashAdminAktif) aria-current="page" @endif
                    class="rounded-full px-3 py-1 text-sm transition {{ $dashAdminAktif ? 'bg-emerald-700 font-semibold text-white shadow-sm hover:bg-emerald-800' : 'text-gray-600 hover:bg-emerald-50 hover:text-emerald-700' }}">Dashboard</a>
                    <a href="{{ route('admin.verifikasi-mitra') }}"
                    @if ($verifAdminAktif) aria-current="page" @endif
                    class="rounded-full px-3 py-1 text-sm transition {{ $verifAdminAktif ? 'bg-emerald-700 font-semibold text-white shadow-sm hover:bg-emerald-800' : 'text-gray-600 hover:bg-emerald-50 hover:text-emerald-700' }}"
                    data-test="verifikasi-mitra-link">Verifikasi Mitra</a>
                    <a href="{{ route('admin.pencairan-dana') }}"
                    @if ($pencairanAdminAktif) aria-current="page" @endif
                    class="rounded-full px-3 py-1 text-sm transition {{ $pencairanAdminAktif ? 'bg-emerald-700 font-semibold text-white shadow-sm hover:bg-emerald-800' : 'text-gray-600 hover:bg-emerald-50 hover:text-emerald-700' }}"
                    data-test="pencairan-dana-link">
                        Pencairan Dana
                        @if ($pencairanMenunggu > 0)
                            <span class="ml-1 inline-block rounded-full bg-amber-100 px-1.5 py-0.5 text-xs text-amber-800 align-middle">{{ $pencairanMenunggu }}</span>
                        @endif
                    </a>
                @else
                    <a href="{{ route('dashboard') }}"
                    @if (request()->routeIs('dashboard', 'tentang-kami')) aria-current="page" @endif
                    class="rounded-full px-3 py-1 text-sm transition {{ request()->routeIs('dashboard', 'tentang-kami') ? 'bg-emerald-700 font-semibold text-white shadow-sm hover:bg-emerald-800' : 'text-gray-600 hover:bg-emerald-50 hover:text-emerald-700' }}">Dashboard</a>
                    {{-- Sisi wisatawan: komponen live (polling) agar "Kelola Mitra" muncul sendiri saat admin menyetujui. --}}
                    @if ($portal === 'wisatawan')
                        <livewire:mitra::kelola-link />
                    @elseif ($adalahMitra)
                        <a href="{{ route('mitra.dashboard') }}"
                        @if ($portal === 'mitra') aria-current="page" @endif
                        class="rounded-full px-3 py-1 text-sm transition {{ $portal === 'mitra' ? 'bg-emerald-700 font-semibold text-white shadow-sm hover:bg-emerald-800' : 'font-medium text-emerald-700 hover:bg-emerald-50' }}"
                        data-test="kelola-mitra-link">Kelola Mitra</a>
                    @endif
                @endif

                @if (! $adalahAdmin && request()->routeIs('dashboard', 'keranjang'))
                    <livewire:wisatawan::cart-button :active="request()->routeIs('keranjang')" />
                @endif

                @php
                    $profilAktif = request()->routeIs('profile.edit', 'security.edit', 'appearance.edit', 'pesanan.riwayat');
                    $kelasProfil = match (true) {
                        $profilAktif && $fotoMitra => 'border-emerald-700 ring-2 ring-emerald-700 ring-offset-2',
                        $profilAktif => 'border-emerald-700 bg-emerald-700 text-white shadow-sm hover:bg-emerald-800',
                        default => 'border-slate-200 text-slate-600 hover:border-emerald-600 hover:bg-emerald-50 hover:text-emerald-700',
                    };
                @endphp
                <a href="{{ route('profile.edit') }}"
                    title="Profil"
                    aria-label="Profil"
                    @if ($profilAktif) aria-current="page" @endif
                    class="inline-flex h-8 w-8 items-center justify-center overflow-hidden rounded-full border transition {{ $kelasProfil }}">
                        @if ($fotoMitra)
                            <img src="{{ $fotoMitra }}" alt="Foto destinasi {{ $user->mitra->nama }}" class="h-full w-full object-cover">
                        @else
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                        @endif
                </a>

                <span class="text-sm text-gray-600">
                    {{ $user?->name }}
                    <span class="ml-1 inline-block text-xs bg-emerald-100 text-emerald-700 px-2 py-0.5 rounded-full align-middle">
                        {{ $labelPeran }}
                    </span>
                </span>

                {{-- Logout lewat endpoint Fortify (logout + invalidate sesi + regenerasi token CSRF) --}}
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <input type="hidden" name="portal" value="{{ $portal }}">
                    <button type="submit" class="text-sm font-medium text-red-600 hover:underline" data-test="logout-button">
                        Logout
                    </button>
                </form>
            </div>
        </div>
    </nav>

    <main class="max-w-5xl mx-auto px-6 py-10">
        <x-explore.alert />

        {{ $slot }}
    </main>
        @persist('toast')
        <flux:toast.group>
            <flux:toast />
        </flux:toast.group>
    @endpersist

    @fluxScripts
</body>
</html>