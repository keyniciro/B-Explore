<?php

use App\Models\ItemPesanan;
use App\Models\PesananMitra;
use App\Models\User;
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

        /** Kode pesanan yang dicari di loket (mengabaikan filter status & tanggal). */
    public string $cari = '';

    /** Hasil aksi centang / batalkan, tampil sebagai banner. */
    public ?string $pesan = null;

    public string $pesanTipe = 'sukses';

    public function updatedCari(): void
    {
        $this->pesan = null;
    }

    public function booted(): void
    {
        // Aksi Livewire tidak melewati middleware route: cek ulang peran di setiap request.
        /** @var User|null $user */
        $user = Auth::user();

        abort_unless($user?->hasRole(User::ROLE_MITRA), 403);
    }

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
        $kode = trim($this->cari);
        $kodeLike = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $kode);

        return PesananMitra::query()
            ->with(['pesanan.pengguna', 'item'])
            ->where('tenant_id', $this->mitra->id)
            ->when(
                $kode !== '',
                // Mode loket: kode dicari di semua status & tanggal.
                fn ($q) => $q->whereHas(
                    'pesanan',
                    fn ($p) => $p->where('nomor_pesanan', 'like', '%'.$kodeLike.'%')
                ),
                fn ($q) => $q
                    ->when($this->filterStatus !== 'semua', fn ($w) => $w->where('status', $this->filterStatus))
                    ->when($this->dariTanggal !== '', fn ($w) => $w->whereDate('created_at', '>=', $this->dariTanggal))
                    ->when($this->sampaiTanggal !== '', fn ($w) => $w->whereDate('created_at', '<=', $this->sampaiTanggal))
            )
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

        /** Loket: pengunjung menukar tiket -> pesanan dicentang selesai, nominal bersih masuk dompet. */
    public function centang(int $pesananMitraId): void
    {
        $tenantId = $this->mitra->id;

        [$tipe, $teks] = DB::transaction(function () use ($pesananMitraId, $tenantId): array {
            $pm = PesananMitra::query()
                ->with('pesanan')
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->findOrFail($pesananMitraId);

            $nomor = $pm->pesanan?->nomor_pesanan ?? ('#'.$pm->pesanan_id);

            // Dicek di dalam kunci baris: layar lama atau klik ganda tidak bisa
            // mencentang kode yang sama dua kali.
            if (! in_array($pm->status, [PesananMitra::STATUS_MENUNGGU, PesananMitra::STATUS_DIPROSES], true)) {
                return ['gagal', "Pesanan {$nomor} sudah berstatus {$pm->status}. Tidak bisa dicentang lagi."];
            }

            $pm->update(['status' => PesananMitra::STATUS_SELESAI]);

            if (! $this->sudahDikreditkan($pm->id, $tenantId)) {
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

                $nominal = (int) $pm->nominal_diterima_mitra;
                $saldoSetelah = $saldoSebelum + $nominal;

                DB::table('dompet_mitra')
                    ->where('tenant_id', $tenantId)
                    ->update(['saldo' => $saldoSetelah, 'updated_at' => now()]);

                DB::table('transaksi_dompet')->insert([
                    'tenant_id' => $tenantId,
                    'tipe' => 'kredit',
                    'jumlah' => $nominal,
                    'saldo_setelah' => $saldoSetelah,
                    'keterangan' => "Hasil penjualan bersih pesanan {$nomor} (dipotong komisi Rp ".number_format($pm->nominal_komisi, 0, ',', '.').')',
                    'pesanan_mitra_id' => $pm->id,
                    'pencairan_id' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return ['sukses', "Pesanan {$nomor} dicentang: tiket sudah ditukar."];
        });

        $this->pesan = $teks;
        $this->pesanTipe = $tipe;
        $this->segarkan();
    }

    /** Koreksi salah pencet: selesai -> menunggu, saldo dompet yang tadi masuk ditarik lagi. */
    public function batalkanCentang(int $pesananMitraId): void
    {
        $tenantId = $this->mitra->id;

        [$tipe, $teks] = DB::transaction(function () use ($pesananMitraId, $tenantId): array {
            $pm = PesananMitra::query()
                ->with('pesanan')
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->findOrFail($pesananMitraId);

            $nomor = $pm->pesanan?->nomor_pesanan ?? ('#'.$pm->pesanan_id);

            if ($pm->status !== PesananMitra::STATUS_SELESAI) {
                return ['gagal', "Pesanan {$nomor} tidak berstatus selesai, jadi tidak ada yang dibatalkan."];
            }

            if ($this->sudahDikreditkan($pm->id, $tenantId)) {
                $nominal = (int) $pm->nominal_diterima_mitra;

                $dompet = DB::table('dompet_mitra')
                    ->where('tenant_id', $tenantId)
                    ->lockForUpdate()
                    ->first();

                $saldoSebelum = (int) ($dompet->saldo ?? 0);

                // Saldo tidak boleh minus (mis. sebagian sudah dicairkan): tolak, status tetap selesai.
                if ($saldoSebelum < $nominal) {
                    return ['gagal', "Pesanan {$nomor} tidak bisa dibatalkan: saldo dompet (Rp ".number_format($saldoSebelum, 0, ',', '.').') lebih kecil dari Rp '.number_format($nominal, 0, ',', '.').' yang sudah dikreditkan. Hubungi admin.'];
                }

                $saldoSetelah = $saldoSebelum - $nominal;

                DB::table('dompet_mitra')
                    ->where('tenant_id', $tenantId)
                    ->update(['saldo' => $saldoSetelah, 'updated_at' => now()]);

                DB::table('transaksi_dompet')->insert([
                    'tenant_id' => $tenantId,
                    'tipe' => 'debit',
                    'jumlah' => $nominal,
                    'saldo_setelah' => $saldoSetelah,
                    'keterangan' => "Koreksi: centang pesanan {$nomor} dibatalkan",
                    'pesanan_mitra_id' => $pm->id,
                    'pencairan_id' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $pm->update(['status' => PesananMitra::STATUS_MENUNGGU]);

            return ['sukses', "Centang pesanan {$nomor} dibatalkan. Status kembali ke Menunggu."];
        });

        $this->pesan = $teks;
        $this->pesanTipe = $tipe;
        $this->segarkan();
    }

    /** True bila nominal pesanan ini sedang tercatat di dompet (total kredit dikurangi debit > 0). */
    private function sudahDikreditkan(int $pesananMitraId, int $tenantId): bool
    {
        $total = fn (string $tipe): int => (int) DB::table('transaksi_dompet')
            ->where('tenant_id', $tenantId)
            ->where('pesanan_mitra_id', $pesananMitraId)
            ->where('tipe', $tipe)
            ->sum('jumlah');

        return ($total('kredit') - $total('debit')) > 0;
    }

    private function segarkan(): void
    {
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
            <p class="mt-1 text-xs text-amber-700">{{ $r['menunggu'] }} menunggu dicentang</p>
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
                {{-- Banner hasil aksi centang / batalkan --}}
        @if ($pesan)
            <div class="rounded-lg border px-4 py-3 text-sm {{ $pesanTipe === 'sukses' ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-rose-50 border-rose-200 text-rose-800' }}">
                {{ $pesan }}
            </div>
        @endif

        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-lg font-semibold text-gray-900">Pesanan Masuk</h2>
                <p class="text-xs text-gray-500">Cari kode pesanan pengunjung, lalu centang Selesai saat tiket ditukar di loket.</p>
            </div>

            <div class="flex flex-wrap gap-1.5 text-xs">
                @foreach (['semua' => 'Semua', 'menunggu' => 'Menunggu', 'selesai' => 'Selesai'] as $kode => $label)
                    <button type="button"
                            wire:click="$set('filterStatus', '{{ $kode }}')"
                            class="rounded-lg px-3 py-1.5 font-medium transition {{ $filterStatus === $kode ? 'bg-emerald-700 text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>

        <div>
            <input type="text" wire:model.live.debounce.300ms="cari" autocomplete="off"
                    placeholder="Cari kode pesanan, contoh: BEX-20261212-LQJD3F"
                    class="w-full rounded-lg border-gray-300 text-sm focus:border-emerald-600 focus:ring-emerald-600">
            @if (trim($cari) !== '')
                <p class="mt-1 text-[11px] text-gray-400">Pencarian mencakup semua status dan tanggal.</p>
            @endif
        </div>

        @if ($this->daftarPesanan->isEmpty())
            <div class="rounded-lg border border-dashed border-gray-200 p-8 text-center text-sm text-gray-500">
                {{ trim($cari) !== '' ? 'Kode pesanan tidak ditemukan. Periksa lagi kodenya.' : 'Belum ada pesanan masuk pada filter ini.' }}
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
                                    @if (in_array($pm->status, ['menunggu', 'diproses'], true))
                                        <button type="button"
                                                wire:click="centang({{ $pm->id }})"
                                                wire:loading.attr="disabled"
                                                class="rounded-lg bg-emerald-700 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-800">
                                            Selesai
                                        </button>
                                    @elseif ($pm->status === 'selesai')
                                        <button type="button"
                                                wire:click="batalkanCentang({{ $pm->id }})"
                                                wire:confirm="Batalkan centang pesanan {{ $pm->pesanan?->nomor_pesanan }}? Status kembali ke Menunggu dan saldo dompet dikurangi."
                                                wire:loading.attr="disabled"
                                                class="rounded-lg bg-rose-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-rose-700">
                                            Batalkan Centang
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