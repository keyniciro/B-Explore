<?php

use App\Models\ItemPesanan;
use App\Models\PesananMitra;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::portal'), Title('Dashboard Mitra')] class extends Component {
    public string $filterStatus = 'semua';

    public string $dariTanggal = '';

    public string $sampaiTanggal = '';

    /** Peta transisi status yang sah (state machine) */
    private const ALUR_STATUS = [
        PesananMitra::STATUS_MENUNGGU => PesananMitra::STATUS_DIPROSES,
        PesananMitra::STATUS_DIPROSES => PesananMitra::STATUS_SELESAI,
    ];

    public function resetFilterTanggal(): void
    {
        $this->dariTanggal = '';
        $this->sampaiTanggal = '';
    }

    #[Computed]
    public function mitra()
    {
        return Auth::user()->mitra;
    }

    #[Computed]
    public function saldoDompet(): int
    {
        return (int) (DB::table('dompet_mitra')
            ->where('tenant_id', $this->mitra->id)
            ->value('saldo') ?? 0);
    }

    /** @return array{pesanan_masuk: int, menunggu: int, tiket_terjual: int, pendapatan_bersih: int} */
    #[Computed]
    public function ringkasan(): array
    {
        $tenantId = $this->mitra->id;

        $aktifQuery = PesananMitra::query()
            ->where('tenant_id', $tenantId)
            ->where('status', '!=', PesananMitra::STATUS_DIBATALKAN)
            ->when($this->dariTanggal !== '', fn ($q) => $q->whereDate('created_at', '>=', $this->dariTanggal))
            ->when($this->sampaiTanggal !== '', fn ($q) => $q->whereDate('created_at', '<=', $this->sampaiTanggal));

        $tiketTerjual = (int) ItemPesanan::query()
            ->whereIn('pesanan_mitra_id', (clone $aktifQuery)->select('id'))
            ->sum('jumlah');

        return [
            'pesanan_masuk' => (clone $aktifQuery)->count(),
            'menunggu' => (clone $aktifQuery)->where('status', PesananMitra::STATUS_MENUNGGU)->count(),
            'tiket_terjual' => $tiketTerjual,
            'pendapatan_bersih' => (int) (clone $aktifQuery)->sum('nominal_diterima_mitra'),
        ];
    }

    /** @return array{items: array<int, array<string, mixed>>, maks: int} */
    #[Computed]
    public function grafikPendapatan(): array
    {
        $rows = PesananMitra::query()
            ->where('tenant_id', $this->mitra->id)
            ->where('status', '!=', PesananMitra::STATUS_DIBATALKAN)
            ->when($this->dariTanggal !== '', fn ($q) => $q->whereDate('created_at', '>=', $this->dariTanggal))
            ->when($this->sampaiTanggal !== '', fn ($q) => $q->whereDate('created_at', '<=', $this->sampaiTanggal))
            ->select([
                DB::raw('DATE(created_at) as tanggal'),
                DB::raw('SUM(nominal_diterima_mitra) as pendapatan'),
                DB::raw('COUNT(*) as total_order'),
            ])
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('tanggal')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'tanggal' => Carbon::parse($row->tanggal)->format('d M'),
                'pendapatan' => (int) $row->pendapatan,
                'total_order' => (int) $row->total_order,
            ])
            ->all();

        $maks = max(1, (int) collect($rows)->max('pendapatan'));

        return [
            'items' => $rows,
            'maks' => $maks,
        ];
    }

    #[Computed]
    public function daftarPesanan()
    {
        return PesananMitra::query()
            ->with(['pesanan.pengguna', 'item'])
            ->where('tenant_id', $this->mitra->id)
            ->when(
                $this->filterStatus !== 'semua',
                fn ($q) => $q->where('status', $this->filterStatus)
            )
            ->when($this->dariTanggal !== '', fn ($q) => $q->whereDate('created_at', '>=', $this->dariTanggal))
            ->when($this->sampaiTanggal !== '', fn ($q) => $q->whereDate('created_at', '<=', $this->sampaiTanggal))
            ->latest()
            ->get();
    }

    #[Computed]
    public function riwayatDompet()
    {
        return DB::table('transaksi_dompet')
            ->leftJoin('pesanan_mitra', 'transaksi_dompet.pesanan_mitra_id', '=', 'pesanan_mitra.id')
            ->leftJoin('pesanan', 'pesanan_mitra.pesanan_id', '=', 'pesanan.id')
            ->where('transaksi_dompet.tenant_id', $this->mitra->id)
            ->when($this->dariTanggal !== '', fn ($q) => $q->whereDate('transaksi_dompet.created_at', '>=', $this->dariTanggal))
            ->when($this->sampaiTanggal !== '', fn ($q) => $q->whereDate('transaksi_dompet.created_at', '<=', $this->sampaiTanggal))
            ->select([
                'transaksi_dompet.*',
                'pesanan.nomor_pesanan',
            ])
            ->orderByDesc('transaksi_dompet.id')
            ->limit(15)
            ->get();
    }

    public function lanjutkanStatus(int $pesananMitraId): void
    {
        $tenantId = $this->mitra->id;

        DB::transaction(function () use ($pesananMitraId, $tenantId): void {
            $pesananMitra = PesananMitra::query()
                ->with('pesanan')
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->findOrFail($pesananMitraId);

            $statusBerikutnya = self::ALUR_STATUS[$pesananMitra->status] ?? null;

            if ($statusBerikutnya === null) {
                return;
            }

            $pesananMitra->update([
                'status' => $statusBerikutnya,
            ]);

            // Jika pesanan selesai, masukkan nominal bersih (setelah potong komisi) ke dompet mitra
            if ($statusBerikutnya === PesananMitra::STATUS_SELESAI) {
                $sudahDikreditkan = DB::table('transaksi_dompet')
                    ->where('tenant_id', $tenantId)
                    ->where('pesanan_mitra_id', $pesananMitra->id)
                    ->where('tipe', 'kredit')
                    ->exists();

                if (! $sudahDikreditkan) {
                    $dompet = DB::table('dompet_mitra')
                        ->where('tenant_id', $tenantId)
                        ->lockForUpdate()
                        ->first();

                    if (! $dompet) {
                        DB::table('dompet_mitra')->insert([
                            'tenant_id' => $tenantId,
                            'saldo' => 0,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $saldoSebelum = 0;
                    } else {
                        $saldoSebelum = (int) $dompet->saldo;
                    }

                    $nominalMasuk = (int) $pesananMitra->nominal_diterima_mitra;
                    $saldoSetelah = $saldoSebelum + $nominalMasuk;

                    DB::table('dompet_mitra')
                        ->where('tenant_id', $tenantId)
                        ->update([
                            'saldo' => $saldoSetelah,
                            'updated_at' => now(),
                        ]);

                    $nomorRef = $pesananMitra->pesanan?->nomor_pesanan ?? ('#' . $pesananMitra->pesanan_id);

                    DB::table('transaksi_dompet')->insert([
                        'tenant_id' => $tenantId,
                        'tipe' => 'kredit',
                        'jumlah' => $nominalMasuk,
                        'saldo_setelah' => $saldoSetelah,
                        'keterangan' => "Hasil penjualan bersih pesanan {$nomorRef} (dipotong komisi Rp " . number_format($pesananMitra->nominal_komisi, 0, ',', '.') . ')',
                        'pesanan_mitra_id' => $pesananMitra->id,
                        'pencairan_id' => null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        });

        unset($this->ringkasan, $this->daftarPesanan, $this->saldoDompet, $this->riwayatDompet, $this->grafikPendapatan);
    }
}; ?>

<div class="space-y-6">
    @php
        $mitra = $this->mitra;
        $r = $this->ringkasan;
        $grafik = $this->grafikPendapatan;
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ $mitra->nama }}</h1>
            <p class="text-gray-500 mt-1">
                Dashboard Mitra
                <span class="ml-1 inline-block text-xs bg-emerald-100 text-emerald-800 px-2 py-0.5 rounded-full align-middle">
                    {{ $mitra->status }}
                </span>
            </p>
        </div>

        <div class="flex flex-wrap items-end gap-3">
            {{-- Filter Rentang Tanggal --}}
            <div class="flex flex-wrap items-end gap-2 rounded-xl bg-white border border-gray-200 p-2.5">
                <div>
                    <label class="block text-[11px] font-medium text-gray-500 mb-0.5">Dari</label>
                    <input type="date" wire:model.live="dariTanggal"
                           class="rounded-lg border-gray-300 text-xs text-gray-700 focus:border-emerald-600 focus:ring-emerald-600">
                </div>
                <div>
                    <label class="block text-[11px] font-medium text-gray-500 mb-0.5">Sampai</label>
                    <input type="date" wire:model.live="sampaiTanggal"
                           class="rounded-lg border-gray-300 text-xs text-gray-700 focus:border-emerald-600 focus:ring-emerald-600">
                </div>
                @if ($dariTanggal !== '' || $sampaiTanggal !== '')
                    <button type="button" wire:click="resetFilterTanggal"
                            class="rounded-lg bg-gray-100 px-2.5 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-200">
                        Reset
                    </button>
                @endif
            </div>

            <a href="{{ route('dashboard') }}" class="text-sm font-medium text-emerald-700 hover:underline pb-2">
                &larr; Ke Halaman Wisatawan
            </a>
        </div>
    </div>

    @include('mitra::partials.kelola-nav')

    {{-- Kartu Ringkasan Kinerja & Saldo Dompet Mitra --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl bg-white border border-gray-200 p-5">
            <p class="text-sm text-gray-500">Total pesanan masuk</p>
            <p class="mt-1 text-3xl font-bold text-gray-900">{{ number_format($r['pesanan_masuk'], 0, ',', '.') }}</p>
            <p class="mt-1 text-xs text-amber-700">{{ $r['menunggu'] }} perlu diproses</p>
        </div>

        <div class="rounded-xl bg-white border border-gray-200 p-5">
            <p class="text-sm text-gray-500">Jumlah tiket terjual</p>
            <p class="mt-1 text-3xl font-bold text-gray-900">{{ number_format($r['tiket_terjual'], 0, ',', '.') }}</p>
            <p class="mt-1 text-xs text-gray-400">Tiket &amp; paket wisata</p>
        </div>

        <div class="rounded-xl bg-white border border-gray-200 p-5">
            <p class="text-sm text-gray-500">Pendapatan bersih (periode)</p>
            <p class="mt-1 text-2xl font-bold text-gray-900">
                Rp {{ number_format($r['pendapatan_bersih'], 0, ',', '.') }}
            </p>
            <p class="mt-1 text-xs text-gray-400">Pesanan non-batal</p>
        </div>

        <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-5">
            <p class="text-sm text-emerald-800">Saldo dompet aktual</p>
            <p class="mt-1 text-2xl font-bold text-emerald-900">
                Rp {{ number_format($this->saldoDompet, 0, ',', '.') }}
            </p>
            <p class="mt-1 text-xs text-emerald-700">Masuk otomatis saat pesanan selesai</p>
        </div>
    </div>

    {{-- Grafik Pendapatan Bersih Harian --}}
    <div class="rounded-xl bg-white border border-gray-200 p-5 space-y-3">
        <div>
            <h2 class="text-base font-semibold text-gray-900">Grafik Pendapatan Bersih Harian</h2>
            <p class="text-xs text-gray-500">Tren pendapatan bersih setelah potongan komisi platform berdasarkan tanggal pesanan.</p>
        </div>

        @if (empty($grafik['items']))
            <div class="rounded-lg border border-dashed border-gray-200 p-6 text-center text-sm text-gray-500">
                Belum ada data grafik pada rentang tanggal yang dipilih.
            </div>
        @else
            <div class="space-y-2.5 pt-1">
                @foreach ($grafik['items'] as $bar)
                    @php
                    $persen = round(($bar['pendapatan'] / $grafik['maks']) * 100);
                    @endphp
                    <div class="space-y-1">
                        <div class="flex justify-between text-xs">
                            <span class="font-medium text-gray-700">
                                {{ $bar['tanggal'] }}
                                <span class="font-normal text-gray-400">({{ $bar['total_order'] }} pesanan)</span>
                            </span>
                            <span class="font-semibold text-emerald-700">
                                Rp {{ number_format($bar['pendapatan'], 0, ',', '.') }}
                            </span>
                        </div>
                        <div class="h-2.5 w-full rounded-full bg-gray-100 overflow-hidden">
                            <div class="h-full rounded-full bg-emerald-600 transition-all duration-300"
                                 @style(['width: ' . max(3, $persen) . '%'])></div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Daftar Pesanan Masuk & Kontrol Status --}}
    <div class="rounded-xl bg-white border border-gray-200 p-5 space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold text-gray-900">Pesanan Masuk</h2>
                <p class="text-xs text-gray-500">Kelola alur pesanan wisatawan dari menunggu hingga selesai.</p>
            </div>

            <div class="flex flex-wrap gap-1.5 text-xs">
                @foreach (['semua' => 'Semua', 'menunggu' => 'Menunggu', 'diproses' => 'Diproses', 'selesai' => 'Selesai', 'dibatalkan' => 'Dibatalkan'] as $kode => $label)
                    <button type="button"
                            wire:click="$set('filterStatus', '{{ $kode }}')"
                            class="rounded-lg px-3 py-1.5 font-medium transition {{ $filterStatus === $kode ? 'bg-emerald-700 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>

        @if ($this->daftarPesanan->isEmpty())
            <div class="rounded-lg border border-dashed border-gray-200 p-8 text-center text-sm text-gray-500">
                Belum ada pesanan masuk pada filter ini.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="py-3 pr-4">No. Pesanan &amp; Pemesan</th>
                            <th class="py-3 pr-4">Item Tiket / Paket</th>
                            <th class="py-3 pr-4">Pendapatan Bersih</th>
                            <th class="py-3 pr-4">Status</th>
                            <th class="py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->daftarPesanan as $pm)
                            <tr wire:key="pesanan-mitra-{{ $pm->id }}" class="align-top">
                                <td class="py-3.5 pr-4">
                                    <p class="font-semibold text-gray-900">{{ $pm->pesanan?->nomor_pesanan ?? '#' . $pm->pesanan_id }}</p>
                                    <p class="text-xs text-gray-500">{{ $pm->pesanan?->pengguna?->name ?? 'Wisatawan' }}</p>
                                    <p class="text-[11px] text-gray-400 mt-0.5">{{ $pm->created_at?->format('d M Y, H:i') }}</p>
                                </td>

                                <td class="py-3.5 pr-4 space-y-1">
                                    @foreach ($pm->item as $item)
                                        <div class="text-xs text-gray-700">
                                            <span class="font-medium">{{ $item->nama_produk_snapshot }}</span>
                                            <span class="text-gray-500">(&times;{{ $item->jumlah }})</span>
                                            @if ($item->tanggal_kunjungan)
                                                <span class="block text-[11px] text-gray-400">
                                                    Kunjungan: {{ $item->tanggal_kunjungan->format('d M Y') }}
                                                </span>
                                            @endif
                                        </div>
                                    @endforeach
                                </td>

                                <td class="py-3.5 pr-4">
                                    <p class="font-semibold text-emerald-700">
                                        Rp {{ number_format($pm->nominal_diterima_mitra, 0, ',', '.') }}
                                    </p>
                                    <p class="text-[11px] text-gray-400">
                                        Kotor Rp {{ number_format($pm->subtotal, 0, ',', '.') }} &minus; Komisi Rp {{ number_format($pm->nominal_komisi, 0, ',', '.') }}
                                    </p>
                                </td>

                                <td class="py-3.5 pr-4">
                                    @php
                                        $badgeClass = match ($pm->status) {
                                            'menunggu' => 'bg-amber-100 text-amber-800',
                                            'diproses' => 'bg-blue-100 text-blue-800',
                                            'selesai' => 'bg-emerald-100 text-emerald-800',
                                            default => 'bg-rose-100 text-rose-800',
                                        };
                                    @endphp
                                    <span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-medium {{ $badgeClass }}">
                                        {{ ucfirst($pm->status) }}
                                    </span>
                                </td>

                                <td class="py-3.5 text-right">
                                    @if ($pm->status === 'menunggu')
                                        <button type="button"
                                                wire:click="lanjutkanStatus({{ $pm->id }})"
                                                wire:loading.attr="disabled"
                                                class="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-blue-700">
                                            Proses Pesanan
                                        </button>
                                    @elseif ($pm->status === 'diproses')
                                        <button type="button"
                                                wire:click="lanjutkanStatus({{ $pm->id }})"
                                                wire:loading.attr="disabled"
                                                class="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-800">
                                            Tandai Selesai
                                        </button>
                                    @else
                                        <span class="text-xs text-gray-400">-</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Riwayat Transaksi Dompet Mitra --}}
    <div class="rounded-xl bg-white border border-gray-200 p-5 space-y-4">
        <div>
            <h2 class="text-lg font-semibold text-gray-900">Riwayat Transaksi Dompet</h2>
            <p class="text-xs text-gray-500">Mutasi saldo masuk dari pesanan yang telah selesai diproses.</p>
        </div>

        @if ($this->riwayatDompet->isEmpty())
            <div class="rounded-lg border border-dashed border-gray-200 p-6 text-center text-sm text-gray-500">
                Belum ada riwayat mutasi dompet pada rentang tanggal ini.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-gray-200 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="py-3 pr-4">Waktu</th>
                            <th class="py-3 pr-4">Tipe</th>
                            <th class="py-3 pr-4">Keterangan</th>
                            <th class="py-3 pr-4 text-right">Nominal</th>
                            <th class="py-3 text-right">Saldo Setelah</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($this->riwayatDompet as $trx)
                            <tr wire:key="trx-dompet-{{ $trx->id }}">
                                <td class="py-3 pr-4 text-xs text-gray-500 whitespace-nowrap">
                                    {{ \Illuminate\Support\Carbon::parse($trx->created_at)->format('d M Y, H:i') }}
                                </td>
                                <td class="py-3 pr-4">
                                    <span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-medium {{ $trx->tipe === 'kredit' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">
                                        {{ $trx->tipe === 'kredit' ? 'Masuk (Kredit)' : 'Keluar (Debit)' }}
                                    </span>
                                </td>
                                <td class="py-3 pr-4 text-xs text-gray-700">
                                    {{ $trx->keterangan ?? ($trx->nomor_pesanan ? 'Pesanan ' . $trx->nomor_pesanan : '-') }}
                                </td>
                                <td class="py-3 pr-4 text-right font-semibold whitespace-nowrap {{ $trx->tipe === 'kredit' ? 'text-emerald-700' : 'text-rose-700' }}">
                                    {{ $trx->tipe === 'kredit' ? '+' : '-' }} Rp {{ number_format($trx->jumlah, 0, ',', '.') }}
                                </td>
                                <td class="py-3 text-right text-xs font-medium text-gray-900 whitespace-nowrap">
                                    Rp {{ number_format($trx->saldo_setelah, 0, ',', '.') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>