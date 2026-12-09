@props(['title' => null, 'lebar' => 'max-w-md'])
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
</head>
<body class="font-serif">
    <div class="relative min-h-screen bg-cover bg-center bg-fixed flex items-center justify-center md:justify-end px-6 md:px-20"
    style="--bg: url('{{ asset('images/bg.jpg') }}'); background-image: var(--bg);">

                {{-- tombol kembali: user yang sudah login ke dashboard-nya, tamu ke halaman awal --}}
        <a href="{{ auth()->user()?->homeUrl() ?? route('home') }}"
            class="fixed top-6 left-6 md:top-10 md:left-16 z-20 inline-flex items-center gap-1.5 rounded-full border-2 border-emerald-600 bg-white/80 px-4 py-1 text-xs font-semibold text-emerald-700 backdrop-blur-sm transition hover:bg-white"
            aria-label="Kembali ke beranda">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
            </svg>
            <span>Kembali</span>
        </a>

        {{-- caption kiri bawah --}}
        <div class="{{ $lebar === 'max-w-md' ? 'hidden lg:block' : 'hidden min-[1150px]:block' }} fixed bottom-10 left-16 z-10 bg-white/40 backdrop-blur-sm rounded-lg px-6 py-4 max-w-sm">
            <p class="italic text-lg font-bold text-gray-900 leading-tight">Welcome to Banyuwangi</p>
            <p class="italic text-lg font-bold text-emerald-700 leading-tight">The Sunrise of Java</p>
        </div>

        {{-- kartu form --}}
            <div class="relative z-10 w-full {{ $lebar }} bg-white rounded-2xl shadow-xl p-10 mt-20 mb-10 md:my-10">
            <h1 class="text-3xl italic font-bold text-center text-gray-900 mb-8">B-Explore</h1>

            <x-explore.alert />

            {{ $slot }}
        </div>
    </div>

    @fluxScripts
</body>
</html>
