<?php

use App\Models\PencairanDana;
use App\Models\TransaksiDompet;
use App\Models\User;
use App\Support\Keuangan\DompetService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Mitra melihat saldo & riwayat, lalu mengajukan penarikan ke rekening bank.
 *
 * Seluruh perubahan saldo lewat DompetService (dana ditahan saat pengajuan; admin yang
 * menyetujui/menolak di /admin/pencairan-dana). Komponen ini TIDAK menerima id mitra dari klien:
 * semua query memakai tenant_id milik pengguna login. booted() memeriksa ulang peran di tiap
 * request Livewire.
 */
new #[Layout('layouts::portal'), Title('Saldo & Penarikan')] class extends Component {
    use WithPagination;

    public ?int $jumlah = null;
    public string $bank = '';
    public string $no_rekening = '';
    public string $atas_nama = '';

    public function booted(): void
    {
        abort_unless(Auth::user()?->hasRole(User::ROLE_MITRA), 403);
    }

    private function mitraId(): int
    {
        return (int) Auth::user()->tenant_id;
    }

    #[Computed]
    public function saldo(): int
    {
        return app(DompetService::class)->saldo($this->mitraId());
    }

    #[Computed]
    public function pengajuanAktif(): ?PencairanDana
    {
        return PencairanDana::query()
            ->where('tenant_id', $this->mitraId())
            ->where('status', PencairanDana::STATUS_DIAJUKAN)
            ->latest('id')
            ->first();
    }

    #[Computed]
    public function riwayatPencairan()
    {
        return PencairanDana::query()
            ->where('tenant_id', $this->mitraId())
            ->latest('id')
            ->limit(10)
            ->get();
    }

    #[Computed]
    public function riwayatTransaksi()
    {
        return TransaksiDompet::query()
            ->where('tenant_id', $this->mitraId())
            ->latest('id')
            ->paginate(10);
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'jumlah' => ['required', 'integer', 'min:'.DompetService::MIN_PENCAIRAN, 'max:1000000000'],
            'bank' => ['required', 'string', 'max:40'],
            'no_rekening' => ['required', 'regex:/^[0-9]{5,20}$/'],
            'atas_nama' => ['required', 'string', 'max:60'],
        ];
    }

    /** @return array<string, string> */
    protected function messages(): array
    {
        return [
            'jumlah.min' => 'Minimal penarikan Rp '.number_format(DompetService::MIN_PENCAIRAN, 0, ',', '.').'.',
            'no_rekening.regex' => 'Nomor rekening hanya berisi angka (5–20 digit).',
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'jumlah' => 'jumlah penarikan', 'bank' => 'nama bank',
            'no_rekening' => 'nomor rekening', 'atas_nama' => 'nama pemilik rekening',
        ];
    }

    public function ajukan(): void
    {
        // Rapikan spasi/strip yang sering ikut tersalin sebelum divalidasi.
        $this->no_rekening = (string) preg_replace('/[\s\-]/', '', $this->no_rekening);

        $data = $this->validate();

        $rekening = trim($data['bank']).' · '.$data['no_rekening'].' · a.n. '.trim($data['atas_nama']);

        try {
            app(DompetService::class)->ajukanPencairan($this->mitraId(), (int) $data['jumlah'], $rekening);
        } catch (\InvalidArgumentException $e) {
            $this->addError('jumlah', $e->getMessage());

            return;
        }

        $this->reset(['jumlah', 'bank', 'no_rekening', 'atas_nama']);
        unset($this->saldo, $this->pengajuanAktif, $this->riwayatPencairan, $this->riwayatTransaksi);
        $this->resetPage();

        session()->flash('status', 'Pengajuan penarikan dikirim. Menunggu persetujuan admin.');
    }
}; ?>

<div>
    @include('mitra::partials.kelola-nav', ['menuAktif' => 'mitra.kelola.dompet'])

    <div class="mb-6">
        <h1 class="text-2xl font-bold text-gray-900">Saldo &amp; Penarikan</h1>
        <p class="text-sm text-gray-500 mt-1">Hasil penjualan (setelah dipotong komisi platform) masuk ke saldo Anda. Tarik ke rekening bank dengan persetujuan admin.</p>
    </div>

    @php($pengajuan = $this->pengajuanAktif)

    <div class="mb-6 grid gap-4 sm:grid-cols-2">
        <div class="rounded-xl bg-white border border-gray-200 p-5" data-test="kartu-saldo">
            <p class="text-sm text-gray-500">Saldo tersedia</p>
            <p class="text-3xl font-bold text-gray-900">Rp {{ number_format($this->saldo, 0, ',', '.') }}</p>
        </div>
        <div class="rounded-xl border p-5 {{ $pengajuan ? 'bg-amber-50 border-amber-200' : 'bg-white border-gray-200' }}" data-test="kartu-pengajuan">
            <p class="text-sm {{ $pengajuan ? 'text-amber-800' : 'text-gray-500' }}">Penarikan menunggu persetujuan</p>
            @if ($pengajuan)
                <p class="text-3xl font-bold text-amber-900">Rp {{ number_format($pengajuan->jumlah, 0, ',', '.') }}</p>
                <p class="text-xs text-amber-800 mt-1">{{ $pengajuan->rekening_tujuan }}</p>
            @else
                <p class="text-3xl font-bold text-gray-900">—</p>
            @endif
        </div>
    </div>

    <form wire:submit="ajukan" class="mb-8 space-y-4 rounded-xl bg-white border border-gray-200 p-6" data-test="form-tarik">
        <h2 class="font-semibold text-gray-900">Ajukan penarikan</h2>

        @if ($pengajuan)
            <p class="text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3" data-test="info-masih-menunggu">
                Anda masih punya pengajuan yang menunggu persetujuan admin. Pengajuan baru bisa dibuat setelah itu diputuskan.
            </p>
        @else
            <p class="text-xs text-gray-500">
                Minimal Rp {{ number_format(\App\Support\Keuangan\DompetService::MIN_PENCAIRAN, 0, ',', '.') }}.
                Dana langsung ditahan dari saldo; bila ditolak, dana dikembalikan.
            </p>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-explore.field label="Jumlah penarikan (Rp)" name="jumlah" type="number" min="1" wire:model="jumlah" required />
                <x-explore.field label="Nama bank" name="bank" wire:model="bank" placeholder="mis. BCA, BRI, Mandiri" required />
                <x-explore.field label="Nomor rekening" name="no_rekening" inputmode="numeric" wire:model="no_rekening" required />
                <x-explore.field label="Nama pemilik rekening" name="atas_nama" wire:model="atas_nama" required />
            </div>

            <x-explore.button class="!w-auto px-6" wire:loading.attr="disabled" wire:target="ajukan" data-test="kirim-pengajuan">
                Ajukan penarikan
            </x-explore.button>
        @endif
    </form>

    <h2 class="mb-2 font-semibold text-gray-900">Riwayat penarikan</h2>
    <div class="mb-8 overflow-x-auto rounded-xl bg-white border border-gray-200">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left text-gray-500">
                <tr>
                    <th class="px-4 py-3">Diajukan</th>
                    <th class="px-4 py-3">Jumlah</th>
                    <th class="px-4 py-3">Rekening</th>
                    <th class="px-4 py-3">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($this->riwayatPencairan as $p)
                    <tr wire:key="pencairan-{{ $p->id }}" data-test="baris-pencairan">
                        <td class="px-4 py-3 text-gray-600">{{ $p->created_at->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-3 font-medium">Rp {{ number_format($p->jumlah, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $p->rekening_tujuan }}</td>
                        <td class="px-4 py-3">
                            <span class="text-xs px-2 py-0.5 rounded-full {{ match ($p->status) {
                                'selesai' => 'bg-emerald-100 text-emerald-700',
                                'ditolak' => 'bg-red-100 text-red-700',
                                default => 'bg-amber-100 text-amber-700',
                            } }}">{{ $p->statusLabel() }}</span>
                            @if ($p->status === 'ditolak' && $p->catatan_admin)
                                <p class="mt-1 text-xs text-red-700">Alasan: {{ $p->catatan_admin }}</p>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-8 text-center text-gray-500">Belum ada penarikan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <h2 class="mb-2 font-semibold text-gray-900">Mutasi saldo</h2>
    <div class="overflow-x-auto rounded-xl bg-white border border-gray-200">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left text-gray-500">
                <tr>
                    <th class="px-4 py-3">Waktu</th>
                    <th class="px-4 py-3">Keterangan</th>
                    <th class="px-4 py-3 text-right">Jumlah</th>
                    <th class="px-4 py-3 text-right">Saldo</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($this->riwayatTransaksi as $t)
                    <tr wire:key="transaksi-{{ $t->id }}" data-test="baris-transaksi">
                        <td class="px-4 py-3 text-gray-600 whitespace-nowrap">{{ $t->created_at->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-3">{{ $t->keterangan ?? '—' }}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap font-medium {{ $t->tipe === 'kredit' ? 'text-emerald-700' : 'text-red-600' }}">
                            {{ $t->tipe === 'kredit' ? '+' : '−' }} Rp {{ number_format($t->jumlah, 0, ',', '.') }}
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap text-gray-600">Rp {{ number_format($t->saldo_setelah, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-8 text-center text-gray-500">Belum ada mutasi saldo.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $this->riwayatTransaksi->links() }}</div>
</div>
