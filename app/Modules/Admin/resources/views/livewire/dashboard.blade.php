<?php

use App\Models\ItemPesanan;
use App\Models\Mitra;
use App\Models\PencairanDana;
use App\Models\PesananMitra;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Dashboard Admin')] class extends Component {
    public string $dariTanggal = '';

    public string $sampaiTanggal = '';

    public function resetFilter(): void
    {
        $this->dariTanggal = '';
        $this->sampaiTanggal = '';
    }

    /** @return array<string, mixed> */
    public function ringkasan(): array
    {
        $perStatus = Mitra::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $pesananAktifQuery = PesananMitra::query()
            ->where('status', '!=', 'dibatalkan')
            ->when($this->dariTanggal !== '', fn ($q) => $q->whereDate('created_at', '>=', $this->dariTanggal))
            ->when($this->sampaiTanggal !== '', fn ($q) => $q->whereDate('created_at', '<=', $this->sampaiTanggal));

        $totalTransaksi = (clone $pesananAktifQuery)->count();
        $totalKomisi = (int) (clone $pesananAktifQuery)->sum('nominal_komisi');

        $tiketTerjual = (int) ItemPesanan::query()
            ->whereIn('pesanan_mitra_id', (clone $pesananAktifQuery)->select('id'))
            ->sum('jumlah');

        $topRow = (clone $pesananAktifQuery)
            ->selectRaw('tenant_id, SUM(subtotal) as total_penjualan, COUNT(*) as jumlah_order')
            ->groupBy('tenant_id')
            ->orderByDesc('total_penjualan')
            ->first();

        $topMitra = $topRow ? Mitra::query()->find($topRow->tenant_id) : null;

        // Data grafik harian (maksimal 10 hari transaksi terakhir sesuai filter)
        $grafikHarian = (clone $pesananAktifQuery)
            ->select([
                DB::raw('DATE(created_at) as tanggal'),
                DB::raw('SUM(subtotal) as omzet'),
                DB::raw('SUM(nominal_komisi) as komisi'),
                DB::raw('COUNT(*) as jumlah_transaksi'),
            ])
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('tanggal')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'tanggal' => Carbon::parse($row->tanggal)->format('d M'),
                'omzet' => (int) $row->omzet,
                'komisi' => (int) $row->komisi,
                'jumlah_transaksi' => (int) $row->jumlah_transaksi,
            ])
            ->all();

        $maksOmzet = max(1, (int) collect($grafikHarian)->max('omzet'));

        return [
            'pending' => (int) ($perStatus[Mitra::STATUS_PENDING] ?? 0),
            'aktif' => (int) ($perStatus[Mitra::STATUS_AKTIF] ?? 0),
            'ditolak' => (int) ($perStatus[Mitra::STATUS_DITOLAK] ?? 0),
            'wisatawan' => User::query()->where('role', User::ROLE_WISATAWAN)->count(),
            'total_transaksi' => $totalTransaksi,
            'total_komisi' => $totalKomisi,
            'tiket_terjual' => $tiketTerjual,
            'top_mitra_nama' => $topMitra?->nama ?? 'Belum ada transaksi',
            'top_mitra_omzet' => (int) ($topRow->total_penjualan ?? 0),
            'top_mitra_order' => (int) ($topRow->jumlah_order ?? 0),
            'grafik_harian' => $grafikHarian,
            'maks_omzet' => $maksOmzet,
        ];
    }

    /** @return array{jumlah: int, nominal: int} */
    public function pencairanMenunggu(): array
    {
        $q = PencairanDana::query()->where('status', PencairanDana::STATUS_DIAJUKAN);

        return ['jumlah' => (clone $q)->count(), 'nominal' => (int) (clone $q)->sum('jumlah')];
    }
}; ?>

<div class="space-y-6">
    @php
    $r = $this->ringkasan();
    $tarik = $this->pencairanMenunggu();
@endphp


    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Dashboard Super Admin</h1>
            <p class="text-gray-500 mt-1">Ringkasan mitra, transaksi, dan komisi platform B-Explore.</p>
        </div>

        {{-- Filter Rentang Tanggal --}}
        <div class="flex flex-wrap items-end gap-2 rounded-xl bg-white border border-gray-200 p-3">
            <div>
                <label class="block text-[11px] font-medium text-gray-500 mb-1">Dari Tanggal</label>
                <input type="date" wire:model.live="dariTanggal"
                       class="rounded-lg border-gray-300 text-xs text-gray-700 focus:border-emerald-600 focus:ring-emerald-600">
            </div>
            <div>
                <label class="block text-[11px] font-medium text-gray-500 mb-1">Sampai Tanggal</label>
                <input type="date" wire:model.live="sampaiTanggal"
                       class="rounded-lg border-gray-300 text-xs text-gray-700 focus:border-emerald-600 focus:ring-emerald-600">
            </div>
            @if ($dariTanggal !== '' || $sampaiTanggal !== '')
                <button type="button" wire:click="resetFilter"
                        class="rounded-lg bg-gray-100 px-3 py-2 text-xs font-medium text-gray-700 hover:bg-gray-200">
                    Reset
                </button>
            @endif
        </div>
    </div>

    {{-- Ringkasan Mitra & Pengguna --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <a href="{{ route('admin.verifikasi-mitra', ['status' => 'pending']) }}"
           class="rounded-xl bg-amber-50 border border-amber-200 p-5 hover:border-amber-400 transition" data-test="kartu-pending">
            <p class="text-sm text-amber-800">Menunggu verifikasi</p>
            <p class="text-3xl font-bold text-amber-900">{{ $r['pending'] }}</p>
        </a>
        <a href="{{ route('admin.verifikasi-mitra', ['status' => 'aktif']) }}"
           class="rounded-xl bg-white border border-gray-200 p-5 hover:border-emerald-400 transition">
            <p class="text-sm text-gray-500">Mitra aktif</p>
            <p class="text-3xl font-bold text-gray-900">{{ $r['aktif'] }}</p>
        </a>
        <a href="{{ route('admin.verifikasi-mitra', ['status' => 'ditolak']) }}"
           class="rounded-xl bg-white border border-gray-200 p-5 hover:border-emerald-400 transition">
            <p class="text-sm text-gray-500">Pengajuan ditolak</p>
            <p class="text-3xl font-bold text-gray-900">{{ $r['ditolak'] }}</p>
        </a>
        <div class="rounded-xl bg-white border border-gray-200 p-5">
            <p class="text-sm text-gray-500">Wisatawan</p>
            <p class="text-3xl font-bold text-gray-900">{{ $r['wisatawan'] }}</p>
        </div>
    </div>

    {{-- Ringkasan Transaksi & Pendapatan Platform --}}
    <div>
        <h2 class="text-base font-semibold text-gray-800 mb-3">
            Performa Transaksi &amp; Komisi Platform
            @if ($dariTanggal !== '' || $sampaiTanggal !== '')
                <span class="text-xs font-normal text-emerald-700">
                    ({{ $dariTanggal ?: 'Awal' }} s.d. {{ $sampaiTanggal ?: 'Sekarang' }})
                </span>
            @endif
        </h2>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-xl bg-white border border-gray-200 p-5">
                <p class="text-sm text-gray-500">Total transaksi</p>
                <p class="mt-1 text-3xl font-bold text-gray-900">{{ number_format($r['total_transaksi'], 0, ',', '.') }}</p>
                <p class="mt-1 text-xs text-gray-400">Pesanan mitra non-batal</p>
            </div>

            <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-5">
                <p class="text-sm text-emerald-800">Total komisi platform</p>
                <p class="mt-1 text-2xl font-bold text-emerald-900">Rp {{ number_format($r['total_komisi'], 0, ',', '.') }}</p>
                <p class="mt-1 text-xs text-emerald-700">Akumulasi nominal_komisi</p>
            </div>

            <div class="rounded-xl bg-white border border-gray-200 p-5">
                <p class="text-sm text-gray-500">Jumlah tiket terjual</p>
                <p class="mt-1 text-3xl font-bold text-gray-900">{{ number_format($r['tiket_terjual'], 0, ',', '.') }}</p>
                <p class="mt-1 text-xs text-gray-400">Total item tiket &amp; paket</p>
            </div>

            <div class="rounded-xl bg-white border border-gray-200 p-5">
                <p class="text-sm text-gray-500">Mitra penjualan tertinggi</p>
                <p class="mt-1 text-lg font-bold text-gray-900 truncate" title="{{ $r['top_mitra_nama'] }}">
                    {{ $r['top_mitra_nama'] }}
                </p>
                <p class="mt-1 text-xs font-medium text-emerald-700">
                    Rp {{ number_format($r['top_mitra_omzet'], 0, ',', '.') }} ({{ $r['top_mitra_order'] }} transaksi)
                </p>
            </div>
        </div>
    </div>

    {{-- Grafik Tren Omzet & Komisi Harian --}}
    <div class="rounded-xl bg-white border border-gray-200 p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-semibold text-gray-900">Grafik Transaksi &amp; Komisi Harian</h2>
                <p class="text-xs text-gray-500">Perbandingan total omzet transaksi dan porsi komisi platform per tanggal.</p>
            </div>
            <div class="flex items-center gap-4 text-xs">
                <span class="inline-flex items-center gap-1.5 text-gray-600">
                    <span class="h-2.5 w-2.5 rounded-sm bg-emerald-600"></span> Omzet Kotor
                </span>
                <span class="inline-flex items-center gap-1.5 text-gray-600">
                    <span class="h-2.5 w-2.5 rounded-sm bg-amber-500"></span> Komisi Platform
                </span>
            </div>
        </div>

        @if (empty($r['grafik_harian']))
            <div class="rounded-lg border border-dashed border-gray-200 p-8 text-center text-sm text-gray-500">
                Belum ada data transaksi pada rentang tanggal ini.
            </div>
        @else
            <div class="space-y-3 pt-2">
                @foreach ($r['grafik_harian'] as $bar)
                    @php
                        $persenOmzet = round(($bar['omzet'] / $r['maks_omzet']) * 100);
                        $persenKomisi = round(($bar['komisi'] / $r['maks_omzet']) * 100);
                    @endphp
                    <div class="space-y-1">
                        <div class="flex justify-between text-xs">
                            <span class="font-medium text-gray-700">
                                {{ $bar['tanggal'] }}
                                <span class="text-gray-400 font-normal">({{ $bar['jumlah_transaksi'] }} order)</span>
                            </span>
                            <span class="text-gray-600">
                                Omzet <strong class="text-gray-900">Rp {{ number_format($bar['omzet'], 0, ',', '.') }}</strong>
                                &bull; Komisi <strong class="text-emerald-700">Rp {{ number_format($bar['komisi'], 0, ',', '.') }}</strong>
                            </span>
                        </div>
                        <div class="h-3 w-full rounded-full bg-gray-100 overflow-hidden flex gap-0.5 p-0.5">
                            <div class="h-full rounded-l-full bg-emerald-600 transition-all duration-300"
                            @style(['width: ' . max(2, $persenOmzet - $persenKomisi) . '%'])></div>
                            <div class="h-full rounded-r-full bg-amber-500 transition-all duration-300"
                            @style(['width: ' . max(2, $persenKomisi) . '%'])></div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="grid gap-4 sm:grid-cols-2">
        <a href="{{ route('admin.pencairan-dana') }}"
           class="rounded-xl border p-5 hover:border-amber-400 transition {{ $tarik['jumlah'] > 0 ? 'bg-amber-50 border-amber-200' : 'bg-white border-gray-200' }}" data-test="kartu-pencairan">
            <p class="text-sm {{ $tarik['jumlah'] > 0 ? 'text-amber-800' : 'text-gray-500' }}">Penarikan dana menunggu</p>
            <p class="text-3xl font-bold {{ $tarik['jumlah'] > 0 ? 'text-amber-900' : 'text-gray-900' }}">{{ $tarik['jumlah'] }}</p>
            <p class="text-xs mt-1 {{ $tarik['jumlah'] > 0 ? 'text-amber-800' : 'text-gray-500' }}">Rp {{ number_format($tarik['nominal'], 0, ',', '.') }}</p>
        </a>
    </div>
</div>