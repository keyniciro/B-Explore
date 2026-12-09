<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Tentang Kami')] class extends Component {
    public string $email = 'b.explore.app@gmail.com';
}; ?>

<div class="space-y-8">
    {{-- Sub-navigasi (sama seperti dashboard) --}}
    <div class="flex flex-wrap items-center justify-between gap-6 rounded-2xl border border-emerald-950/5 bg-white px-5 py-3.5 shadow-sm">
        <nav class="flex flex-wrap items-center gap-6 md:gap-16 lg:ml-24 text-sm font-medium text-slate-700">
            <a href="{{ route('dashboard') }}" wire:navigate
            class="border-b-2 border-transparent pb-1 hover:text-emerald-700">Beranda</a>
            <a href="{{ route('dashboard', ['tab' => 'tiket']) }}" wire:navigate
            class="border-b-2 border-transparent pb-1 hover:text-emerald-700">Tiket</a>
            <a href="{{ route('dashboard', ['tab' => 'paket']) }}" wire:navigate
            class="border-b-2 border-transparent pb-1 hover:text-emerald-700">Paket Tour</a>
            <a href="{{ route('dashboard', ['tab' => 'destinasi']) }}" wire:navigate
            class="border-b-2 border-transparent pb-1 hover:text-emerald-700">Destinasi</a>
            <a href="{{ route('tentang-kami') }}" wire:navigate aria-current="page"
            class="border-b-2 border-emerald-700 pb-1 font-semibold text-emerald-700">Tentang kami</a>
        </nav>
    </div>

    {{-- Hero --}}
    <section class="relative h-[300px] overflow-hidden rounded-2xl bg-slate-900">
        <img src="{{ asset('images/tentang_kami.jpg') }}"
             alt="Jalan rindang di bawah pohon trembesi"
             class="absolute inset-0 h-full w-full object-cover">
        <div class="absolute inset-0 bg-gradient-to-r from-black/75 via-black/45 to-black/10"></div>

        <div class="relative z-10 flex h-full flex-col justify-center px-6 sm:px-10">
            <p class="text-[11px] font-bold tracking-widest text-[#39d96b] uppercase">Tentang Kami</p>
            <h1 class="mt-2 text-3xl font-extrabold leading-tight text-white sm:text-4xl">
                Jelajahi Banyuwangi<br>
                <span class="text-[#39d96b]">dengan lebih mudah</span>
            </h1>
            <p class="mt-3 max-w-md text-xs leading-relaxed text-white/90 sm:text-sm">
                B-Explore adalah platform pemesanan tiket dan paket wisata yang menghubungkan wisatawan dengan mitra destinasi terverifikasi di Banyuwangi.
            </p>
        </div>
    </section>

    {{-- Siapa kami --}}
    <section class="grid grid-cols-1 items-center gap-6 rounded-2xl border border-slate-200/80 bg-white p-6 md:grid-cols-2">
        <div>
            <p class="text-[11px] font-bold tracking-widest text-emerald-700 uppercase">Siapa Kami</p>
            <h2 class="mt-1 text-xl font-extrabold leading-snug text-slate-900">
                Platform wisata lokal yang transparan dan terpercaya
            </h2>
            <p class="mt-3 text-sm leading-relaxed text-slate-600">
                B-Explore dibangun untuk memudahkan wisatawan menemukan dan memesan pengalaman terbaik di Banyuwangi. Kami mempertemukan pengelola destinasi dan penyedia paket tour lokal dengan wisatawan dalam satu alur pemesanan yang jelas, dari memilih hingga membayar.
            </p>
            <p class="mt-3 text-sm leading-relaxed text-slate-600">
                Setiap mitra melalui proses verifikasi sebelum menawarkan layanannya, sehingga wisatawan dapat memesan dengan lebih tenang.
            </p>
        </div>

        <img src="{{ asset('images/bg.jpg') }}"
             alt="Pemandangan kawah dan matahari terbit"
             class="h-56 w-full rounded-xl object-cover">
    </section>

    {{-- Yang kami tawarkan --}}
    <section>
        <p class="text-[11px] font-bold tracking-widest text-emerald-700 uppercase">Yang Kami Tawarkan</p>
        <h2 class="mt-1 text-xl font-extrabold text-slate-900">Tiga cara untuk memulai perjalanan Anda</h2>

        <div class="mt-5 grid grid-cols-1 gap-4 md:grid-cols-3">
            <div class="rounded-xl border border-slate-200/80 bg-white p-5">
                <h3 class="text-sm font-bold text-slate-900">Tiket</h3>
                <p class="mt-2 text-xs leading-relaxed text-slate-600">
                    Tiket masuk dan layanan pendukung destinasi, dipesan sesuai tanggal kunjungan Anda.
                </p>
                <a href="{{ route('dashboard') }}#tiket" class="mt-3 inline-block text-xs font-bold text-emerald-700 hover:underline">Lihat tiket →</a>
            </div>

            <div class="rounded-xl border border-slate-200/80 bg-white p-5">
                <h3 class="text-sm font-bold text-slate-900">Paket Tour</h3>
                <p class="mt-2 text-xs leading-relaxed text-slate-600">
                    Paket perjalanan dari mitra lokal dengan fasilitas yang tercantum jelas sejak awal.
                </p>
                <a href="{{ route('dashboard') }}#paket-tour" class="mt-3 inline-block text-xs font-bold text-emerald-700 hover:underline">Lihat paket →</a>
            </div>

            <div class="rounded-xl border border-slate-200/80 bg-white p-5">
                <h3 class="text-sm font-bold text-slate-900">Destinasi</h3>
                <p class="mt-2 text-xs leading-relaxed text-slate-600">
                    Pilihan destinasi unggulan Banyuwangi untuk membantu Anda merencanakan perjalanan.
                </p>
                <a href="{{ route('dashboard') }}#destinasi" class="mt-3 inline-block text-xs font-bold text-emerald-700 hover:underline">Lihat destinasi →</a>
            </div>
        </div>
    </section>

    {{-- Komitmen --}}
    <section class="rounded-2xl border border-emerald-900/10 bg-[#eaf6ef] p-6">
        <p class="text-[11px] font-bold tracking-widest text-emerald-800 uppercase">Komitmen Kami</p>
        <h2 class="mt-1 text-xl font-extrabold text-slate-900">Perjalanan yang lebih aman dan nyaman</h2>

        <div class="mt-5 grid grid-cols-1 gap-5 md:grid-cols-3">
            <div>
                <h3 class="text-sm font-bold text-slate-900">Transparan</h3>
                <p class="mt-1 text-xs leading-relaxed text-slate-600">
                    Harga, fasilitas, dan ketersediaan ditampilkan apa adanya dan diperbarui otomatis.
                </p>
            </div>
            <div>
                <h3 class="text-sm font-bold text-slate-900">Terverifikasi</h3>
                <p class="mt-1 text-xs leading-relaxed text-slate-600">
                    Mitra ditinjau admin sebelum dapat menjual tiket maupun paket wisata.
                </p>
            </div>
            <div>
                <h3 class="text-sm font-bold text-slate-900">Praktis</h3>
                <p class="mt-1 text-xs leading-relaxed text-slate-600">
                    Satu keranjang untuk tiket dan paket dari berbagai mitra, dengan riwayat pesanan tersimpan di profil.
                </p>
            </div>
        </div>
    </section>

    {{-- Kontak --}}
    <section class="flex flex-col gap-6 rounded-2xl border border-slate-200/80 bg-white p-6 md:flex-row md:items-center md:justify-between">
        <div class="max-w-md">
            <p class="text-[11px] font-bold tracking-widest text-emerald-700 uppercase">Hubungi Kami</p>
            <h2 class="mt-1 text-xl font-extrabold text-slate-900">Ada pertanyaan atau ingin bekerja sama?</h2>
            <p class="mt-2 text-sm leading-relaxed text-slate-600">
                Tim B-Explore siap membantu pertanyaan seputar pemesanan, kemitraan, maupun saran untuk pengembangan platform.
            </p>
        </div>

        <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 md:min-w-[280px]">
            <p class="text-[11px] font-bold tracking-widest text-emerald-800 uppercase">Email</p>
            <a href="mailto:{{ $email }}?subject=Pertanyaan%20B-Explore"
               class="mt-1 block break-all text-sm font-bold text-emerald-700 hover:underline"
               data-test="email-kontak">
                {{ $email }}
            </a>
            <p class="mt-2 text-xs text-slate-500">Banyuwangi, Jawa Timur</p>
            <a href="mailto:{{ $email }}?subject=Pertanyaan%20B-Explore"
               class="mt-3 inline-block rounded-lg bg-emerald-700 px-4 py-2 text-xs font-semibold text-white transition hover:bg-emerald-800">
                Kirim Email
            </a>
        </div>
    </section>

    <div>
        <a href="{{ route('dashboard') }}" class="text-sm font-medium text-emerald-700 hover:underline">← Kembali ke beranda</a>
    </div>
</div>