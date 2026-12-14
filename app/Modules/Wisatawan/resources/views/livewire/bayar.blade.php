<?php

use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Support\Pembayaran\PembayaranService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Pembayaran')] class extends Component {
    #[Locked]
    public string $nomor = '';

    /** Jumlah pengecekan otomatis yang sudah dilakukan (dibatasi supaya tidak menembak Midtrans tanpa henti). */
    #[Locked]
    public int $cekKe = 0;

    public ?string $galat = null;

    public ?string $info = null;

    public function mount(string $nomor): void
    {
        $this->nomor = $nomor;

        if ($this->pesanan->status === Pesanan::STATUS_MENUNGGU_PEMBAYARAN) {
            $this->siapkan();
        }
    }

    /** Tombol "Bayar sekarang": pastikan token ada, lalu minta browser membuka popup Snap. */
    public function bayar(): void
    {
        if (! $this->siapkan()) {
            return;
        }

        $this->dispatch('buka-snap', token: $this->pembayaran?->snap_token);
    }

    /** Tombol "Cek status pembayaran": tanya Midtrans sekarang juga. */
    public function cekStatus(): void
    {
        $this->galat = null;
        $this->info = null;

        $hasil = $this->sinkron();

        if ($hasil?->status === Pesanan::STATUS_MENUNGGU_PEMBAYARAN) {
            $this->info = 'Belum ada pembayaran yang masuk di Midtrans. Jika baru saja membayar, tunggu beberapa saat lalu cek lagi.';
        }
    }

    /** Dipanggil wire:poll: cadangan bila webhook belum / tidak masuk. */
    public function cekOtomatis(): void
    {
        if ($this->cekKe >= 100
            || $this->pesanan->status !== Pesanan::STATUS_MENUNGGU_PEMBAYARAN
            || blank($this->pembayaran?->snap_token)) {
            return;
        }

        $this->cekKe++;
        $this->sinkron(senyap: true);
    }

    /** Dipanggil setelah popup selesai / ditutup dengan hasil. */
    public function sesudahPopup(): void
    {
        $this->info = 'Pembayaran sedang dikonfirmasi. Halaman ini memperbarui diri otomatis.';
        $this->sinkron(senyap: true);
    }

    private function siapkan(): bool
    {
        $this->galat = null;

        try {
            app(PembayaranService::class)->siapkanSnap($this->pesanan);
            $this->segarkan();

            return true;
        } catch (\DomainException $e) {
            $this->galat = $e->getMessage();
        } catch (\Throwable $e) {
            report($e);
            $this->galat = 'Layanan pembayaran belum bisa dihubungi. Coba lagi sebentar lagi.';
        }

        return false;
    }

    private function sinkron(bool $senyap = false): ?Pesanan
    {
        try {
            $hasil = app(PembayaranService::class)->sinkronDariMidtrans($this->pesanan);
        } catch (\Throwable $e) {
            report($e);

            if (! $senyap) {
                $this->galat = 'Belum bisa memeriksa status ke Midtrans. Coba lagi sebentar lagi.';
            }

            return null;
        }

        $this->segarkan();

        return $hasil;
    }

    private function segarkan(): void
    {
        unset($this->pesanan, $this->pembayaran);
    }

    #[Computed]
    public function pesanan(): Pesanan
    {
        $pesanan = Pesanan::with(['mitraPesanan.mitra', 'mitraPesanan.item'])
            ->where('nomor_pesanan', $this->nomor)
            ->where('pengguna_id', Auth::id())
            ->first();

        abort_unless($pesanan !== null, 404);

        return $pesanan;
    }

    #[Computed]
    public function pembayaran(): ?Pembayaran
    {
        return Pembayaran::where('pesanan_id', $this->pesanan->id)->first();
    }
}; ?>

@php
    $pesanan = $this->pesanan;
    $pembayaran = $this->pembayaran;
    $gateway = app(\App\Support\Pembayaran\MidtransGateway::class);

    $menunggu = $pesanan->status === \App\Models\Pesanan::STATUS_MENUNGGU_PEMBAYARAN;
    $lunas = in_array($pesanan->status, [
        \App\Models\Pesanan::STATUS_DIBAYAR,
        \App\Models\Pesanan::STATUS_DIPROSES,
        \App\Models\Pesanan::STATUS_SELESAI,
    ], true);
    $lewatBatas = $menunggu && ($pembayaran?->kedaluwarsa_pada?->isPast() ?? false);
    $warna = match ($pesanan->status) {
        \App\Models\Pesanan::STATUS_MENUNGGU_PEMBAYARAN => 'bg-amber-100 text-amber-700',
        \App\Models\Pesanan::STATUS_DIBATALKAN, \App\Models\Pesanan::STATUS_KEDALUWARSA => 'bg-slate-200 text-slate-600',
        default => 'bg-emerald-100 text-emerald-700',
    };
@endphp

<div class="mx-auto max-w-3xl space-y-6"
    wire:poll.6s="cekOtomatis"
    data-client-key="{{ $gateway->clientKey() }}"
    data-snap-url="{{ $gateway->snapJsUrl() }}">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <p class="text-[11px] font-bold tracking-widest text-emerald-700 uppercase">Pembayaran</p>
            <h1 class="mt-1 text-2xl font-extrabold text-slate-900">Selesaikan Pembayaran</h1>
        </div>
        <a href="{{ route('pesanan.riwayat') }}" wire:navigate class="text-sm font-medium text-emerald-700 hover:underline">â† Riwayat pesanan</a>
    </div>

    @if (session('status'))
        <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
            {{ session('status') }}
        </div>
    @endif

    @if ($info && $menunggu)
        <div class="rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-800">
            {{ $info }}
        </div>
    @endif

    @if ($galat)
        <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">
            {{ $galat }}
        </div>
    @endif

    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
        <div class="flex items-start justify-between gap-3">
            <div>
                <p class="text-xs text-slate-500">Nomor pesanan</p>
                <p class="text-base font-extrabold text-slate-900">{{ $pesanan->nomor_pesanan }}</p>
            </div>
            <span class="rounded-full px-2.5 py-1 text-xs font-semibold {{ $warna }}">{{ $pesanan->statusLabel() }}</span>
        </div>

        <div class="mt-4 space-y-3 border-t border-slate-100 pt-4">
            @foreach ($pesanan->mitraPesanan as $bagian)
                <div wire:key="bagian-{{ $bagian->id }}">
                    <p class="text-xs font-semibold text-slate-600">{{ $bagian->mitra?->nama ?? 'Mitra' }}</p>
                    <ul class="mt-1 space-y-1.5">
                        @foreach ($bagian->item as $item)
                            <li wire:key="item-{{ $item->id }}" class="flex items-start justify-between gap-3 text-sm">
                                <span class="text-slate-800">
                                    {{ $item->nama_produk_snapshot }}
                                    <span class="text-xs text-slate-500">
                                        Â· {{ $item->jumlah }}x
                                        @if ($item->tanggal_kunjungan)
                                            Â· {{ $item->tanggal_kunjungan->format('d/m/Y') }}
                                        @endif
                                    </span>
                                </span>
                                <span class="shrink-0 font-semibold text-slate-900">Rp.{{ number_format($item->subtotal, 0, ',', '.') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>

        <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-4">
            <span class="text-sm font-semibold text-slate-600">Total bayar</span>
            <span class="text-lg font-extrabold text-emerald-700">Rp.{{ number_format($pesanan->total_bayar, 0, ',', '.') }}</span>
        </div>
    </section>

    @if ($lunas)
        <section class="rounded-2xl border border-emerald-200 bg-emerald-50 p-5 text-center">
            <h2 class="text-lg font-extrabold text-emerald-800">Pembayaran diterima</h2>
            <p class="mt-1 text-sm text-emerald-700">Terima kasih! Tiket dan paket Anda sudah terkonfirmasi.</p>
            <a href="{{ route('pesanan.riwayat') }}" wire:navigate
               class="mt-4 inline-block rounded-xl bg-emerald-700 px-5 py-2.5 text-sm font-bold text-white transition hover:bg-emerald-800">
                Lihat riwayat pesanan
            </a>
        </section>
    @elseif ($menunggu)
        <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
            @if ($pembayaran?->kedaluwarsa_pada)
                <p class="text-sm text-slate-600">
                    Bayar sebelum
                    <span class="font-bold text-slate-900">{{ $pembayaran->kedaluwarsa_pada->format('H:i, d/m/Y') }}</span>.
                </p>
            @endif

            @if ($lewatBatas)
                <p class="mt-3 text-sm font-semibold text-rose-600">Batas waktu pembayaran sudah lewat.</p>
            @else
                <button type="button"
                        wire:click="bayar"
                        wire:loading.attr="disabled"
                        wire:target="bayar"
                        class="mt-4 w-full rounded-xl bg-emerald-700 px-4 py-3 text-sm font-bold text-white transition hover:bg-emerald-800 disabled:cursor-not-allowed disabled:bg-slate-300">
                    <span wire:loading.remove wire:target="bayar">Bayar sekarang</span>
                    <span wire:loading wire:target="bayar">Menyiapkan pembayaran...</span>
                </button>

                @if ($pembayaran?->snap_redirect_url)
                    <p class="mt-3 text-center text-xs text-slate-500">
                        Popup tidak muncul?
                        <a href="{{ $pembayaran->snap_redirect_url }}" target="_blank" rel="noopener"
                           class="font-semibold text-emerald-700 hover:underline">Buka halaman pembayaran Midtrans</a>
                    </p>
                @endif
            @endif

            <button type="button"
                    wire:click="cekStatus"
                    wire:loading.attr="disabled"
                    wire:target="cekStatus"
                    class="mt-3 w-full rounded-xl border border-slate-300 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-60">
                <span wire:loading.remove wire:target="cekStatus">Cek status pembayaran</span>
                <span wire:loading wire:target="cekStatus">Memeriksa...</span>
            </button>

            @include('wisatawan::partials.cara-membayar')
        </section>
    @else
        <section class="rounded-2xl border border-slate-200 bg-slate-50 p-5 text-center">
            <p class="text-sm font-semibold text-slate-700">Pesanan ini sudah tidak bisa dibayar ({{ $pesanan->statusLabel() }}).</p>
            <a href="{{ route('dashboard') }}" wire:navigate
               class="mt-3 inline-block text-sm font-medium text-emerald-700 hover:underline">Kembali ke beranda</a>
        </section>
    @endif
</div>

@script
<script>
    const kunciKlien = $wire.$el.dataset.clientKey;
    const urlSnap = $wire.$el.dataset.snapUrl;

    // Skrip Snap dimuat sekali, saat pertama dibutuhkan (aman untuk navigasi wire:navigate).
    const muatSnap = () => {
        if (window.snap) return Promise.resolve();
        if (window.__muatSnapBX) return window.__muatSnapBX;

        window.__muatSnapBX = new Promise((resolve, reject) => {
            const skrip = document.createElement('script');
            skrip.src = urlSnap;
            skrip.setAttribute('data-client-key', kunciKlien);
            skrip.onload = () => resolve();
            skrip.onerror = () => {
                window.__muatSnapBX = null;
                reject(new Error('snap.js gagal dimuat'));
            };
            document.head.appendChild(skrip);
        });

        return window.__muatSnapBX;
    };

    $wire.on('buka-snap', async (e) => {
        const token = e?.token ?? e?.[0]?.token ?? e?.[0] ?? null;

        if (! token) {
            alert('Token pembayaran belum tersedia. Coba klik "Bayar sekarang" sekali lagi.');
            return;
        }

        try {
            await muatSnap();
        } catch (err) {
            alert('Skrip pembayaran gagal dimuat. Pakai tautan "Buka halaman pembayaran Midtrans" di bawah tombol.');
            return;
        }

        window.snap.pay(token, {
            onSuccess: () => $wire.sesudahPopup(),
            onPending: () => $wire.sesudahPopup(),
            onError: () => $wire.sesudahPopup(),
            onClose: () => {},
        });
    });
</script>
@endscript