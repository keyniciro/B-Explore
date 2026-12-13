<?php

use App\Models\PencairanDana;
use App\Models\User;
use App\Support\Keuangan\DompetService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Super admin memutuskan pengajuan penarikan saldo mitra.
 *
 * "Setujui" = admin menyatakan dana sudah/akan ditransfer manual ke rekening tujuan (aplikasi
 * belum memindahkan uang sungguhan). "Tolak" = dana yang ditahan dikembalikan ke saldo mitra.
 * Keputusan lewat DompetService: baris dikunci & status asal diperiksa, jadi dua admin yang
 * menekan tombol bersamaan tidak memutuskan dua kali.
 */
new #[Layout('layouts::portal'), Title('Pencairan Dana')] class extends Component {
    use WithPagination;

    /** Tab yang aktif: diajukan | selesai | ditolak */
    #[Url(as: 'status')]
    public string $filter = PencairanDana::STATUS_DIAJUKAN;

    public ?int $tolakId = null;
    public string $alasan = '';
    public string $pesan = '';
    public string $jenisPesan = 'sukses';

    public function updatedFilter(): void
    {
        $this->resetPage();
        $this->batalTolak();
    }

    /** @return array{jumlah: int, nominal: int} */
    public function ringkasanMenunggu(): array
    {
        $this->admin();

        $q = PencairanDana::query()->where('status', PencairanDana::STATUS_DIAJUKAN);

        return ['jumlah' => (clone $q)->count(), 'nominal' => (int) (clone $q)->sum('jumlah')];
    }

    public function daftarPencairan()
    {
        $this->admin();

        $status = in_array($this->filter, [PencairanDana::STATUS_DIAJUKAN, PencairanDana::STATUS_SELESAI, PencairanDana::STATUS_DITOLAK], true)
            ? $this->filter
            : PencairanDana::STATUS_DIAJUKAN;

        return PencairanDana::query()
            ->with(['mitra', 'pemroses'])
            ->where('status', $status)
            ->when(
                $status === PencairanDana::STATUS_DIAJUKAN,
                fn ($q) => $q->orderBy('created_at')->orderBy('id'),   // yang paling lama menunggu di atas
                fn ($q) => $q->latest('diproses_pada')->latest('id'),
            )
            ->paginate(10);
    }

    public function setujui(int $id): void
    {
        $berhasil = app(DompetService::class)->setujuiPencairan($id, $this->admin());
        $this->umpan($berhasil, 'Penarikan disetujui. Pastikan dana sudah ditransfer ke rekening tujuan.');
    }

    public function mulaiTolak(int $id): void
    {
        $this->admin();
        $this->tolakId = $id;
        $this->alasan = '';
        $this->resetErrorBag();
    }

    public function batalTolak(): void
    {
        $this->tolakId = null;
        $this->alasan = '';
        $this->resetErrorBag();
    }

    public function tolak(): void
    {
        $admin = $this->admin();

        $this->validate(
            ['alasan' => ['required', 'string', 'min:10', 'max:500']],
            [
                'required' => ':attribute wajib diisi.',
                'min' => ':attribute minimal :min karakter.',
                'max' => ':attribute maksimal :max karakter.',
            ],
            ['alasan' => 'Alasan penolakan'],
        );

        if ($this->tolakId === null) {
            return;
        }

        $berhasil = app(DompetService::class)->tolakPencairan($this->tolakId, trim($this->alasan), $admin);
        $this->batalTolak();
        $this->umpan($berhasil, 'Penarikan ditolak. Dana dikembalikan ke saldo mitra.');
    }

    /** Aksi Livewire adalah endpoint tersendiri: periksa ulang hak admin di tiap aksi. */
    private function admin(): User
    {
        $user = Auth::user();

        abort_unless($user instanceof User && $user->hasRole(User::ROLE_ADMIN), 403);

        return $user;
    }

    private function umpan(bool $berhasil, string $sukses): void
    {
        $this->pesan = $berhasil
            ? $sukses
            : 'Pengajuan ini sudah diputuskan (mungkin oleh admin lain). Daftar sudah dimuat ulang.';
        $this->jenisPesan = $berhasil ? 'sukses' : 'gagal';
    }
}; ?>

<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-gray-900">Pencairan Dana</h1>
        <p class="text-gray-500 mt-1">Tinjau pengajuan penarikan saldo dari mitra.</p>
    </div>

    @php($menunggu = $this->ringkasanMenunggu())

    <div class="rounded-xl border p-5 {{ $menunggu['jumlah'] > 0 ? 'bg-amber-50 border-amber-200' : 'bg-white border-gray-200' }}" data-test="ringkasan-menunggu">
        <p class="text-sm {{ $menunggu['jumlah'] > 0 ? 'text-amber-800' : 'text-gray-500' }}">Menunggu persetujuan</p>
        <p class="text-3xl font-bold {{ $menunggu['jumlah'] > 0 ? 'text-amber-900' : 'text-gray-900' }}">
            {{ $menunggu['jumlah'] }} <span class="text-base font-medium">pengajuan · Rp {{ number_format($menunggu['nominal'], 0, ',', '.') }}</span>
        </p>
    </div>

    @if ($pesan !== '')
        <div class="rounded-lg border text-sm px-4 py-3 {{ $jenisPesan === 'sukses' ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-amber-50 border-amber-200 text-amber-800' }}"
             data-test="pesan-pencairan">
            {{ $pesan }}
        </div>
    @endif

    {{-- Tab status --}}
    <div class="flex flex-wrap gap-2">
        @foreach (['diajukan' => 'Menunggu', 'selesai' => 'Disetujui', 'ditolak' => 'Ditolak'] as $nilai => $label)
            <button type="button" wire:click="$set('filter', '{{ $nilai }}')"
                class="px-4 py-1.5 rounded-full text-sm border transition cursor-pointer {{ $filter === $nilai ? 'bg-emerald-700 text-white border-emerald-700' : 'bg-white text-gray-600 border-gray-300 hover:border-emerald-400' }}"
                data-test="tab-{{ $nilai }}">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @php($daftar = $this->daftarPencairan())

    <div class="space-y-4">
        @forelse ($daftar as $p)
            <div class="rounded-xl bg-white border border-gray-200 p-5" wire:key="pencairan-{{ $p->id }}" data-test="kartu-pencairan">
                <div class="flex flex-col sm:flex-row gap-4">
                    <div class="flex-1 space-y-1">
                        <h2 class="font-semibold text-gray-900">{{ $p->mitra?->nama ?? 'Mitra #'.$p->tenant_id }}</h2>
                        <p class="text-2xl font-bold text-gray-900">Rp {{ number_format($p->jumlah, 0, ',', '.') }}</p>
                        <p class="text-sm text-gray-600">Rekening tujuan: <span class="font-medium">{{ $p->rekening_tujuan }}</span></p>
                        <p class="text-xs text-gray-400">
                            Diajukan {{ $p->created_at->format('d/m/Y H:i') }}
                            @if ($p->diproses_pada)
                                · Diputuskan {{ $p->diproses_pada->format('d/m/Y H:i') }} oleh {{ $p->pemroses?->name ?? '-' }}
                            @endif
                        </p>
                        @if ($p->status === 'ditolak' && $p->catatan_admin)
                            <p class="text-sm text-red-700">Alasan penolakan: {{ $p->catatan_admin }}</p>
                        @endif
                    </div>

                    @if ($p->status === 'diajukan')
                        <div class="flex sm:flex-col gap-2 sm:items-end">
                            <button type="button" wire:click="setujui({{ $p->id }})"
                                wire:confirm="Setujui penarikan Rp {{ number_format($p->jumlah, 0, ',', '.') }} untuk {{ $p->mitra?->nama }}? Pastikan dana sudah ditransfer ke {{ $p->rekening_tujuan }}."
                                class="bg-emerald-700 hover:bg-emerald-800 text-white text-sm px-4 py-2 rounded-lg cursor-pointer"
                                data-test="setujui-pencairan">Setujui</button>
                            <button type="button" wire:click="mulaiTolak({{ $p->id }})"
                                class="bg-white border border-red-300 text-red-600 hover:bg-red-50 text-sm px-4 py-2 rounded-lg cursor-pointer"
                                data-test="tolak-pencairan">Tolak</button>
                        </div>
                    @endif
                </div>

                @if ($tolakId === $p->id)
                    <div class="mt-4 border-t border-gray-100 pt-4 space-y-2" data-test="form-tolak-pencairan">
                        <label for="alasan" class="block text-sm text-gray-600">Alasan penolakan (akan dilihat mitra)</label>
                        <textarea id="alasan" wire:model="alasan" rows="3"
                            class="w-full rounded-lg border px-4 py-2 focus:outline-none focus:ring-2 focus:ring-emerald-500 {{ $errors->has('alasan') ? 'border-red-400' : 'border-gray-300' }}"></textarea>
                        @error('alasan')
                            <p class="text-xs text-red-600">{{ $message }}</p>
                        @enderror
                        <div class="flex gap-2">
                            <button type="button" wire:click="tolak"
                                class="bg-red-600 hover:bg-red-700 text-white text-sm px-4 py-2 rounded-lg cursor-pointer"
                                data-test="kirim-tolak-pencairan">Kirim penolakan</button>
                            <button type="button" wire:click="batalTolak"
                                class="bg-white border border-gray-300 text-gray-700 text-sm px-4 py-2 rounded-lg cursor-pointer">Batal</button>
                        </div>
                    </div>
                @endif
            </div>
        @empty
            <div class="rounded-xl bg-white border border-gray-200 p-8 text-center text-sm text-gray-500" data-test="kosong">
                Tidak ada pengajuan dengan status ini.
            </div>
        @endforelse
    </div>

    {{ $daftar->links() }}
</div>
