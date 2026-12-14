<?php

use App\Models\ItemPesanan;
use App\Models\JadwalPaket;
use App\Models\PaketWisata;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Mitra mengatur jadwal keberangkatan + kuota untuk paket wisata miliknya sendiri.
 *
 * Aturan keamanan sama dengan halaman paket: booted() memeriksa ulang peran di setiap request
 * Livewire; paket SELALU dicari lewat where('tenant_id', mitra login) sehingga ID dari klien
 * milik mitra lain => 404; jadwal SELALU dicari lewat paket yang sudah terbukti milik mitra.
 *
 * Perilaku di sisi wisatawan (TouristCartService): paket yang belum punya jadwal tidak dibatasi
 * kuota; begitu punya jadwal, hanya tanggal berstatus "dibuka" yang masih punya sisa kuota yang
 * bisa dipesan. Status "penuh" diatur otomatis (kuota_terisi >= kuota), mitra hanya memilih
 * dibuka / ditutup.
 */
new #[Layout('layouts::portal'), Title('Jadwal & Kuota')] class extends Component {
    use WithPagination;

    #[Url(as: 'paket')]
    public ?int $paketId = null;

    /** mendatang | semua */
    public string $tampil = 'mendatang';

    public ?int $editingId = null;
    public bool $formTerbuka = false;

    public string $tanggal_berangkat = '';
    public ?int $kuota = null;
    public string $status = JadwalPaket::STATUS_DIBUKA;

    public string $pesan = '';
    public string $jenisPesan = 'sukses';

    public function booted(): void
    {
        abort_unless(Auth::user()?->hasRole(User::ROLE_MITRA), 403);
    }

    public function mount(): void
    {
        $valid = $this->paketId !== null && $this->milikku()->whereKey($this->paketId)->exists();

        if (! $valid) {
            $id = $this->milikku()->orderBy('nama')->value('id');
            $this->paketId = $id !== null ? (int) $id : null;
        }
    }

    private function mitraId(): int
    {
        return (int) Auth::user()->tenant_id;
    }

    /** @return \Illuminate\Database\Eloquent\Builder<PaketWisata> */
    private function milikku()
    {
        return PaketWisata::query()->where('tenant_id', $this->mitraId());
    }

    /** Paket terpilih; null bila belum memilih atau bukan milik mitra ini. */
    private function paketAktif(): ?PaketWisata
    {
        return $this->paketId === null ? null : $this->milikku()->find($this->paketId);
    }

    public function updatedPaketId(): void
    {
        $this->resetPage();
        $this->batal();
        $this->pesan = '';
    }

    public function updatedTampil(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function daftarPaket()
    {
        return $this->milikku()->orderBy('nama')->get(['id', 'nama', 'status']);
    }

    #[Computed]
    public function paketTerpilih(): ?PaketWisata
    {
        return $this->paketAktif();
    }

    #[Computed]
    public function daftarJadwal()
    {
        $paket = $this->paketTerpilih;
        if ($paket === null) {
            return null;
        }

        return JadwalPaket::query()
            ->where('paket_id', $paket->id)
            ->when($this->tampil === 'mendatang', fn ($q) => $q->where('tanggal_berangkat', '>=', now()->toDateString()))
            ->orderBy('tanggal_berangkat')
            ->paginate(10);
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'tanggal_berangkat' => ['required', 'date_format:Y-m-d'],
            'kuota' => ['required', 'integer', 'min:1', 'max:10000'],
            'status' => ['required', Rule::in([JadwalPaket::STATUS_DIBUKA, JadwalPaket::STATUS_DITUTUP])],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return ['tanggal_berangkat' => 'tanggal berangkat', 'kuota' => 'kuota'];
    }

    public function tambah(): void
    {
        $paket = $this->paketAktif() ?? abort(404);
        Gate::authorize('update', $paket);

        $this->resetForm();
        $this->pesan = '';
        $this->formTerbuka = true;
    }

    public function edit(int $id): void
    {
        $paket = $this->paketAktif() ?? abort(404);
        Gate::authorize('update', $paket);

        $jadwal = JadwalPaket::query()->where('paket_id', $paket->id)->findOrFail($id);

        $this->resetValidation();
        $this->pesan = '';
        $this->editingId = $jadwal->id;
        $this->tanggal_berangkat = $jadwal->tanggal_berangkat->toDateString();
        $this->kuota = $jadwal->kuota;
        $this->status = $jadwal->status === JadwalPaket::STATUS_DITUTUP
            ? JadwalPaket::STATUS_DITUTUP
            : JadwalPaket::STATUS_DIBUKA;
        $this->formTerbuka = true;
    }

    public function simpan(): void
    {
        $paket = $this->paketAktif() ?? abort(404);
        Gate::authorize('update', $paket);

        $data = $this->validate();

        DB::transaction(function () use ($paket, $data): void {
            if ($this->editingId === null) {
                $jadwal = new JadwalPaket;
                $jadwal->forceFill(['paket_id' => $paket->id, 'kuota_terisi' => 0]);
            } else {
                // Dikunci: checkout yang berjalan bersamaan menunggu, jadi kuota_terisi yang dibaca terbaru.
                $jadwal = JadwalPaket::query()->where('paket_id', $paket->id)->lockForUpdate()->findOrFail($this->editingId);
            }

            $tanggalBerubah = ! $jadwal->exists || $jadwal->tanggal_berangkat->toDateString() !== $data['tanggal_berangkat'];
            if ($tanggalBerubah && $data['tanggal_berangkat'] < now()->toDateString()) {
                throw ValidationException::withMessages(['tanggal_berangkat' => 'Tanggal berangkat tidak boleh di masa lalu.']);
            }

            $kembar = JadwalPaket::query()
                ->where('paket_id', $paket->id)
                ->where('tanggal_berangkat', $data['tanggal_berangkat'])
                ->when($jadwal->exists, fn ($q) => $q->whereKeyNot($jadwal->id))
                ->exists();
            if ($kembar) {
                throw ValidationException::withMessages(['tanggal_berangkat' => 'Sudah ada jadwal untuk tanggal ini. Ubah jadwal yang sudah ada.']);
            }

            $terisi = (int) $jadwal->kuota_terisi;
            if ($data['kuota'] < $terisi) {
                throw ValidationException::withMessages(['kuota' => "Kuota tidak boleh kurang dari peserta yang sudah memesan ({$terisi})."]);
            }

            // "penuh" otomatis; mitra hanya memilih dibuka / ditutup.
            $status = $data['status'];
            if ($status === JadwalPaket::STATUS_DIBUKA && $data['kuota'] <= $terisi) {
                $status = JadwalPaket::STATUS_PENUH;
            }

            $jadwal->forceFill([
                'tanggal_berangkat' => $data['tanggal_berangkat'],
                'kuota' => $data['kuota'],
                'status' => $status,
            ])->save();
        });

        session()->flash('status', $this->editingId ? 'Jadwal diperbarui.' : 'Jadwal ditambahkan.');
        $this->resetForm();
        $this->formTerbuka = false;
    }

    /** Buka <-> tutup penjualan satu tanggal tanpa mengubah kuota. */
    public function alihkanStatus(int $id): void
    {
        $paket = $this->paketAktif() ?? abort(404);
        Gate::authorize('update', $paket);

        DB::transaction(function () use ($paket, $id): void {
            $jadwal = JadwalPaket::query()->where('paket_id', $paket->id)->lockForUpdate()->findOrFail($id);

            if ($jadwal->status === JadwalPaket::STATUS_DITUTUP) {
                $jadwal->status = $jadwal->kuota_terisi >= $jadwal->kuota
                    ? JadwalPaket::STATUS_PENUH
                    : JadwalPaket::STATUS_DIBUKA;
            } else {
                $jadwal->status = JadwalPaket::STATUS_DITUTUP;
            }

            $jadwal->save();
        });

        $this->pesan = 'Status jadwal diperbarui.';
        $this->jenisPesan = 'sukses';
    }

    public function hapus(int $id): void
    {
        $paket = $this->paketAktif() ?? abort(404);
        Gate::authorize('update', $paket);

        $dihapus = DB::transaction(function () use ($paket, $id): bool {
            $jadwal = JadwalPaket::query()->where('paket_id', $paket->id)->lockForUpdate()->findOrFail($id);

            $adaPemesan = $jadwal->kuota_terisi > 0
                || ItemPesanan::query()->where('jadwal_paket_id', $jadwal->id)->exists();
            if ($adaPemesan) {
                return false;
            }

            $jadwal->delete();

            return true;
        });

        if (! $dihapus) {
            $this->pesan = 'Jadwal ini sudah punya pemesan sehingga tidak bisa dihapus. Tutup saja agar tidak menerima pesanan baru.';
            $this->jenisPesan = 'gagal';

            return;
        }

        if ($this->editingId === $id) {
            $this->resetForm();
            $this->formTerbuka = false;
        }
        $this->pesan = 'Jadwal dihapus.';
        $this->jenisPesan = 'sukses';
    }

    public function batal(): void
    {
        $this->resetForm();
        $this->formTerbuka = false;
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'tanggal_berangkat', 'kuota', 'status']);
        $this->resetValidation();
    }
}; ?>

<div>
    @include('mitra::partials.kelola-nav', ['menuAktif' => 'mitra.kelola.jadwal'])

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Jadwal &amp; Kuota</h1>
            <p class="text-sm text-gray-500 mt-1">Atur tanggal keberangkatan dan jumlah peserta yang bisa dipesan untuk tiap paket.</p>
        </div>
        @if ($this->paketTerpilih)
            <button type="button" wire:click="tambah" data-test="tambah-jadwal"
                    class="rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-medium px-4 py-2 cursor-pointer">
                + Tambah Jadwal
            </button>
        @endif
    </div>

    @if ($this->daftarPaket->isEmpty())
        <div class="rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm px-4 py-3" data-test="tanpa-paket">
            Anda belum punya paket wisata. Buat paket dulu di menu
            <a href="{{ route('mitra.kelola.paket') }}" wire:navigate class="underline font-medium">Paket Wisata</a>,
            lalu atur jadwalnya di sini.
        </div>
    @else
        @if ($pesan !== '')
            <div class="mb-4 rounded-lg border text-sm px-4 py-3 {{ $jenisPesan === 'sukses' ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-amber-50 border-amber-200 text-amber-800' }}"
                 data-test="pesan-jadwal">
                {{ $pesan }}
            </div>
        @endif

        <div class="mb-4 flex flex-wrap items-end gap-4">
            <div>
                <label for="paketId" class="block text-sm text-gray-600 mb-1">Paket</label>
                <select id="paketId" wire:model.live="paketId" data-test="pilih-paket"
                        class="w-full sm:w-72 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    @foreach ($this->daftarPaket as $p)
                        <option value="{{ $p->id }}">{{ $p->nama }}{{ $p->status === 'aktif' ? '' : ' (nonaktif)' }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="tampil" class="block text-sm text-gray-600 mb-1">Tampilkan</label>
                <select id="tampil" wire:model.live="tampil"
                        class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    <option value="mendatang">Jadwal mendatang</option>
                    <option value="semua">Semua (termasuk lampau)</option>
                </select>
            </div>
        </div>

        @if ($this->paketTerpilih)
            @if ($this->paketTerpilih->maks_peserta !== null || $this->paketTerpilih->min_peserta > 1)
                <p class="mb-3 text-xs text-gray-500">
                    Pesanan per transaksi: minimal {{ $this->paketTerpilih->min_peserta }} peserta{{ $this->paketTerpilih->maks_peserta !== null ? ', maksimal '.$this->paketTerpilih->maks_peserta : '' }}
                    (diatur di halaman Paket Wisata).
                </p>
            @endif

            @if ($formTerbuka)
                <form wire:submit="simpan" class="mb-8 space-y-4 rounded-xl bg-white border border-gray-200 p-6" data-test="form-jadwal">
                    <h2 class="font-semibold text-gray-900">{{ $editingId ? 'Ubah Jadwal' : 'Jadwal Baru' }} · {{ $this->paketTerpilih->nama }}</h2>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <x-explore.field label="Tanggal berangkat" name="tanggal_berangkat" type="date" wire:model="tanggal_berangkat" required />
                        <x-explore.field label="Kuota (jumlah peserta)" name="kuota" type="number" min="1" wire:model="kuota" required />
                        <div>
                            <label for="status" class="block text-sm text-gray-600 mb-1">Status</label>
                            <select id="status" wire:model="status"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
                                <option value="dibuka">Dibuka</option>
                                <option value="ditutup">Ditutup</option>
                            </select>
                            @error('status') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <p class="text-xs text-gray-500">Status "penuh" diatur otomatis saat kuota habis terpesan.</p>

                    <div class="flex gap-3">
                        <x-explore.button class="!w-auto px-6" wire:loading.attr="disabled" wire:target="simpan">Simpan</x-explore.button>
                        <button type="button" wire:click="batal" class="text-sm text-gray-600 hover:underline cursor-pointer">Batal</button>
                    </div>
                </form>
            @endif

            @php($jadwal = $this->daftarJadwal)

            <div class="overflow-x-auto rounded-xl bg-white border border-gray-200">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 text-left text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Tanggal berangkat</th>
                            <th class="px-4 py-3">Kuota</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($jadwal as $j)
                            @php($lewat = $j->tanggal_berangkat->toDateString() < now()->toDateString())
                            <tr wire:key="jadwal-{{ $j->id }}" data-test="baris-jadwal">
                                <td class="px-4 py-3 font-medium text-gray-900">
                                    {{ $j->tanggal_berangkat->locale('id')->translatedFormat('l, d F Y') }}
                                </td>
                                <td class="px-4 py-3">
                                    <span class="font-medium">{{ $j->kuota_terisi }}</span> / {{ $j->kuota }} terpesan
                                    <span class="text-xs text-gray-500">· sisa {{ $j->sisaKuota() }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    @if ($lewat)
                                        <span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">Lewat</span>
                                    @else
                                        <span class="text-xs px-2 py-0.5 rounded-full {{ match ($j->status) {
                                            'dibuka' => 'bg-emerald-100 text-emerald-700',
                                            'penuh' => 'bg-amber-100 text-amber-700',
                                            default => 'bg-gray-100 text-gray-600',
                                        } }}">{{ $j->status }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <button type="button" wire:click="edit({{ $j->id }})" class="text-emerald-700 hover:underline cursor-pointer">Ubah</button>
                                    @unless ($lewat)
                                        <button type="button" wire:click="alihkanStatus({{ $j->id }})" class="ml-3 text-gray-600 hover:underline cursor-pointer">
                                            {{ $j->status === 'ditutup' ? 'Buka' : 'Tutup' }}
                                        </button>
                                    @endunless
                                    <button type="button" wire:click="hapus({{ $j->id }})"
                                            wire:confirm="Hapus jadwal ini?"
                                            class="ml-3 text-red-600 hover:underline cursor-pointer">Hapus</button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-gray-500" data-test="jadwal-kosong">
                                    Belum ada jadwal. Selama belum ada jadwal, paket ini bisa dipesan wisatawan di tanggal mana pun tanpa batas kuota.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $jadwal?->links() }}</div>
        @endif
    @endif
</div>
