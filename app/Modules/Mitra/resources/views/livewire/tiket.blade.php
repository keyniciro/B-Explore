<?php

use App\Models\Destinasi;
use App\Models\JenisTiket;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Mitra mengelola jenis tiket miliknya sendiri. Pola keamanan sama dengan paket wisata:
 * peran dicek di booted(), query dibatasi tenant_id, dan Policy di setiap aksi.
 */
new #[Layout('layouts::portal'), Title('Jenis Tiket')] class extends Component {
    use WithPagination;

    public ?int $editingId = null;
    public bool $formTerbuka = false;
    public string $search = '';

    public ?int $destinasi_id = null;
    public string $nama = '';
    public string $deskripsi = '';
    public ?int $harga = null;
    public ?int $kuota_harian = null;
    public ?string $berlaku_dari = null;
    public ?string $berlaku_sampai = null;
    public string $status = 'aktif';

    public function booted(): void
    {
        /** @var User|null $user */
        $user = Auth::user();

        abort_unless($user?->hasRole(User::ROLE_MITRA), 403);
    }

    private function mitraId(): int
    {
        return (int) Auth::user()->tenant_id;
    }

    /** @return \Illuminate\Database\Eloquent\Builder<JenisTiket> */
    private function milikku()
    {
        return JenisTiket::query()->where('tenant_id', $this->mitraId());
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function daftarTiket()
    {
        return $this->milikku()
            ->with('destinasi:id,nama')
            ->when($this->search !== '', fn ($q) => $q->where('nama', 'like', '%'.$this->search.'%'))
            ->latest()
            ->paginate(10);
    }

    /** Destinasi aktif yang ditautkan ke mitra ini (biasanya satu). */
    #[Computed]
    public function destinasiSaya()
    {
        return Destinasi::query()
            ->where('status', 'aktif')
            ->whereIn('id', DB::table('mitra_destinasi')->where('mitra_id', $this->mitraId())->select('destinasi_id'))
            ->orderBy('nama')
            ->get(['id', 'nama']);
    }

    /** @return array<string, mixed> */
    protected function rules(): array
    {
        return [
            'destinasi_id' => [
                'required', 'integer',
                Rule::exists('destinasi', 'id')->where('status', 'aktif'),
                // wajib destinasi yang ditautkan ke mitra ini (bukan destinasi mitra lain)
                Rule::exists('mitra_destinasi', 'destinasi_id')->where('mitra_id', $this->mitraId()),
            ],
            'nama' => ['required', 'string', 'max:150'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
            'harga' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'kuota_harian' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'berlaku_dari' => ['nullable', 'date'],
            'berlaku_sampai' => ['nullable', 'date', 'after_or_equal:berlaku_dari'],
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'destinasi_id' => 'destinasi', 'nama' => 'nama tiket', 'kuota_harian' => 'kuota harian',
            'berlaku_dari' => 'berlaku dari', 'berlaku_sampai' => 'berlaku sampai',
        ];
    }

    public function tambah(): void
    {
        Gate::authorize('create', JenisTiket::class);
        $this->resetForm();
        $this->formTerbuka = true;
    }

    public function simpan(): void
    {
        Gate::authorize('create', JenisTiket::class);

        // Satu mitra satu destinasi: tidak perlu memilih, otomatis memakai destinasinya.
        if ($this->destinasiSaya->count() === 1) {
            $this->destinasi_id = $this->destinasiSaya->first()->id;
        }

        $data = $this->validate();

        // string kosong dari input => null
        $data['berlaku_dari'] = $data['berlaku_dari'] ?: null;
        $data['berlaku_sampai'] = $data['berlaku_sampai'] ?: null;
        $data['deskripsi'] = $data['deskripsi'] ?: null;

        if ($this->editingId === null) {
            $tiket = new JenisTiket;
            $tiket->forceFill(['tenant_id' => $this->mitraId()]);
            $tiket->fill($data)->save();
            $pesan = 'Jenis tiket dibuat.';
        } else {
            $tiket = $this->milikku()->findOrFail($this->editingId);
            Gate::authorize('update', $tiket);
            $tiket->update($data);
            $pesan = 'Jenis tiket diperbarui.';
        }

        session()->flash('status', $pesan);
        $this->resetForm();
        $this->formTerbuka = false;
    }

    public function edit(int $id): void
    {
        $tiket = $this->milikku()->findOrFail($id);
        Gate::authorize('update', $tiket);

        $this->resetValidation();
        $this->editingId = $tiket->id;
        $this->destinasi_id = $tiket->destinasi_id;
        $this->nama = $tiket->nama;
        $this->deskripsi = (string) $tiket->deskripsi;
        $this->harga = $tiket->harga;
        $this->kuota_harian = $tiket->kuota_harian;
        $this->berlaku_dari = $tiket->berlaku_dari?->format('Y-m-d');
        $this->berlaku_sampai = $tiket->berlaku_sampai?->format('Y-m-d');
        $this->status = $tiket->status;
        $this->formTerbuka = true;
    }

    public function hapus(int $id): void
    {
        $tiket = $this->milikku()->findOrFail($id);
        Gate::authorize('delete', $tiket);

        // Pesanan lama aman: FK item pesanan ke jenis_tiket memakai nullOnDelete.
        $tiket->delete();

        if ($this->editingId === $tiket->id) {
            $this->resetForm();
            $this->formTerbuka = false;
        }
        session()->flash('status', "Tiket {$tiket->nama} dihapus.");
    }

    public function batal(): void
    {
        $this->resetForm();
        $this->formTerbuka = false;
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingId', 'destinasi_id', 'nama', 'deskripsi', 'harga', 'kuota_harian',
            'berlaku_dari', 'berlaku_sampai', 'status',
        ]);
        $this->resetValidation();
    }
}; ?>

<div>
    @include('mitra::partials.kelola-nav', ['menuAktif' => 'mitra.kelola.tiket'])

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold text-gray-900">Jenis Tiket</h1>
        <button type="button" wire:click="tambah" data-test="tambah-tiket"
                class="rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-medium px-4 py-2 cursor-pointer">
            + Tambah Tiket
        </button>
    </div>

    @if ($this->destinasiSaya->isEmpty())
        <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm px-4 py-3">
            Destinasi Anda belum ditautkan ke akun mitra, jadi tiket belum bisa dibuat. Hubungi admin.
        </div>
    @endif

    @if ($formTerbuka)
        <form wire:submit="simpan" class="mb-8 space-y-4 rounded-xl bg-white border border-gray-200 p-6" data-test="form-tiket">
            <h2 class="font-semibold text-gray-900">{{ $editingId ? 'Ubah Tiket' : 'Tiket Baru' }}</h2>

            @if ($this->destinasiSaya->count() === 1)
                <p class="text-sm text-gray-600">
                    Destinasi: <span class="font-medium text-gray-900">{{ $this->destinasiSaya->first()->nama }}</span>
                </p>
            @elseif ($this->destinasiSaya->count() > 1)
                <div>
                    <label for="destinasi_id" class="block text-sm text-gray-600 mb-1">Destinasi</label>
                    <select id="destinasi_id" wire:model="destinasi_id"
                            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        <option value="">— Pilih destinasi —</option>
                        @foreach ($this->destinasiSaya as $d)
                            <option value="{{ $d->id }}">{{ $d->nama }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            @error('destinasi_id') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror

            <x-explore.field label="Nama Tiket" name="nama" wire:model="nama" required />
            <x-explore.field label="Deskripsi" name="deskripsi" type="textarea" wire:model="deskripsi" />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-explore.field label="Harga (Rp)" name="harga" type="number" min="0" wire:model="harga" required />
                <x-explore.field label="Kuota harian (kosong = tanpa batas)" name="kuota_harian" type="number" min="1" wire:model="kuota_harian" />
                <x-explore.field label="Berlaku dari" name="berlaku_dari" type="date" wire:model="berlaku_dari" />
                <x-explore.field label="Berlaku sampai" name="berlaku_sampai" type="date" wire:model="berlaku_sampai" />
                <div>
                    <label for="status" class="block text-sm text-gray-600 mb-1">Status</label>
                    <select id="status" wire:model="status"
                            class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        <option value="aktif">Aktif</option>
                        <option value="nonaktif">Nonaktif</option>
                    </select>
                </div>
            </div>

            <div class="flex gap-3">
                <x-explore.button class="!w-auto px-6" wire:loading.attr="disabled" wire:target="simpan">Simpan</x-explore.button>
                <button type="button" wire:click="batal" class="text-sm text-gray-600 hover:underline cursor-pointer">Batal</button>
            </div>
        </form>
    @endif

    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nama tiket…"
           class="mb-4 w-full sm:w-72 rounded-lg border border-gray-300 px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">

    <div class="overflow-x-auto rounded-xl bg-white border border-gray-200">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left text-gray-500">
                <tr>
                    <th class="px-4 py-3">Tiket</th>
                    <th class="px-4 py-3">Destinasi</th>
                    <th class="px-4 py-3">Harga</th>
                    <th class="px-4 py-3">Kuota/hari</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($this->daftarTiket as $t)
                    <tr wire:key="tiket-{{ $t->id }}">
                        <td class="px-4 py-3 font-medium text-gray-900">{{ $t->nama }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $t->destinasi?->nama ?? '—' }}</td>
                        <td class="px-4 py-3">Rp {{ number_format($t->harga, 0, ',', '.') }}</td>
                        <td class="px-4 py-3">{{ $t->kuota_harian ?? '∞' }}</td>
                        <td class="px-4 py-3">
                            <span class="text-xs px-2 py-0.5 rounded-full {{ $t->status === 'aktif' ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-600' }}">{{ $t->status }}</span>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <button type="button" wire:click="edit({{ $t->id }})" class="text-emerald-700 hover:underline cursor-pointer">Ubah</button>
                            <button type="button" wire:click="hapus({{ $t->id }})"
                                    wire:confirm="Hapus tiket {{ $t->nama }}?"
                                    class="ml-3 text-red-600 hover:underline cursor-pointer">Hapus</button>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-gray-500">Belum ada jenis tiket.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $this->daftarTiket->links() }}</div>
</div>
