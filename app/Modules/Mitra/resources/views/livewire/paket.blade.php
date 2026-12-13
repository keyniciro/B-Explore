<?php

use App\Models\Destinasi;
use App\Models\Kategori;
use App\Models\PaketWisata;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Mitra mengelola paket wisata miliknya sendiri.
 *
 * Request update Livewire TIDAK melewati middleware route, jadi booted() memeriksa ulang
 * peran di setiap request. Semua query dibatasi where('tenant_id', mitra login); ID dari klien
 * tidak dipercaya: findOrFail lewat query itu => 404 bila data milik mitra lain.
 * Destinasi tidak dikelola di sini: hanya dipilih dari destinasi yang ditautkan ke mitra ini.
 */
new #[Layout('layouts::portal'), Title('Paket Wisata')] class extends Component {
    use WithPagination;

    public ?int $editingId = null;
    public bool $formTerbuka = false;
    public string $search = '';

    public string $nama = '';
    public ?int $kategori_id = null;
    public string $deskripsi = '';
    public ?int $durasi_hari = 1;
    public ?int $durasi_malam = 0;
    public ?int $harga = null;
    public ?int $min_peserta = 1;
    public ?int $maks_peserta = null;
    public string $status = 'aktif';
    /** @var list<int|string> */
    public array $destinasi_ids = [];

    use \App\Support\Tenancy\IsiMitraContext;

    private function mitraId(): int
    {
        return (int) Auth::user()->tenant_id;
    }

    /** @return \Illuminate\Database\Eloquent\Builder<PaketWisata> */
    private function milikku()
    {
        return PaketWisata::query()->where('tenant_id', $this->mitraId());
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function daftarPaket()
    {
        return $this->milikku()
            ->with(['kategori:id,nama', 'destinasi:id,nama'])
            ->when($this->search !== '', fn($q) => $q->where('nama', 'like', '%' . $this->search . '%'))
            ->latest()
            ->paginate(10);
    }

    #[Computed]
    public function daftarKategori()
    {
        return Kategori::query()
            ->orderBy('nama')
            ->get(['id', 'nama']);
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
            'nama' => ['required', 'string', 'max:150'],
            'kategori_id' => ['nullable', 'integer', Rule::exists('kategori', 'id')],
            'deskripsi' => ['nullable', 'string', 'max:5000'],
            'durasi_hari' => ['required', 'integer', 'min:1', 'max:60'],
            'durasi_malam' => ['required', 'integer', 'min:0', 'max:60'],
            'harga' => ['required', 'integer', 'min:0', 'max:1000000000'],
            'min_peserta' => ['required', 'integer', 'min:1', 'max:1000'],
            'maks_peserta' => ['nullable', 'integer', 'gte:min_peserta', 'max:1000'],
            'status' => ['required', Rule::in(['aktif', 'nonaktif'])],
            'destinasi_ids' => ['required', 'array', 'min:1'],
            'destinasi_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('destinasi', 'id')->where('status', 'aktif'),
                // wajib destinasi yang ditautkan ke mitra ini (bukan destinasi mitra lain)
                Rule::exists('mitra_destinasi', 'destinasi_id')->where('mitra_id', $this->mitraId()),
            ],
        ];
    }

    /** @return array<string, string> */
    protected function validationAttributes(): array
    {
        return [
            'nama' => 'nama paket',
            'kategori_id' => 'kategori',
            'durasi_hari' => 'durasi hari',
            'durasi_malam' => 'durasi malam',
            'min_peserta' => 'minimal peserta',
            'maks_peserta' => 'maksimal peserta',
            'destinasi_ids' => 'destinasi',
        ];
    }

    public function tambah(): void
    {
        Gate::authorize('create', PaketWisata::class);
        $this->resetForm();
        $this->formTerbuka = true;
    }

    public function simpan(): void
    {
        Gate::authorize('create', PaketWisata::class);

        // Satu mitra satu destinasi: tidak perlu memilih, otomatis memakai destinasinya.
        if ($this->destinasiSaya->count() === 1) {
            $this->destinasi_ids = [$this->destinasiSaya->first()->id];
        }

        $data = $this->validate();

        DB::transaction(function () use ($data): void {
            if ($this->editingId === null) {
                $paket = new PaketWisata();
                $paket->forceFill(['tenant_id' => $this->mitraId(), 'slug' => $this->slugUnik($data['nama'])]);
            } else {
                $paket = $this->milikku()->findOrFail($this->editingId);
                Gate::authorize('update', $paket);
            }

            $atribut = collect($data)->except('destinasi_ids')->all();
            $atribut['deskripsi'] = $atribut['deskripsi'] ?: null;

            $paket->fill($atribut);
            $paket->save();

            $sinkron = [];
            foreach (array_values($data['destinasi_ids']) as $urutan => $id) {
                $sinkron[(int) $id] = ['urutan' => $urutan + 1];
            }
            $paket->destinasi()->sync($sinkron);
        });

        session()->flash('status', $this->editingId ? 'Paket diperbarui.' : 'Paket dibuat.');
        $this->resetForm();
        $this->formTerbuka = false;
    }

    public function edit(int $id): void
    {
        $paket = $this->milikku()->with('destinasi:id')->findOrFail($id);
        Gate::authorize('update', $paket);

        $this->resetValidation();
        $this->editingId = $paket->id;
        $this->nama = $paket->nama;
        $this->kategori_id = $paket->kategori_id;
        $this->deskripsi = (string) $paket->deskripsi;
        $this->durasi_hari = $paket->durasi_hari;
        $this->durasi_malam = $paket->durasi_malam;
        $this->harga = $paket->harga;
        $this->min_peserta = $paket->min_peserta;
        $this->maks_peserta = $paket->maks_peserta;
        $this->status = $paket->status;
        $this->destinasi_ids = $paket->destinasi->pluck('id')->map(fn($v) => (int) $v)->all();
        $this->formTerbuka = true;
    }

    public function hapus(int $id): void
    {
        $paket = $this->milikku()->findOrFail($id);
        Gate::authorize('delete', $paket);

        // Pesanan lama aman: FK item pesanan ke paket memakai nullOnDelete.
        $paket->delete();

        if ($this->editingId === $paket->id) {
            $this->resetForm();
            $this->formTerbuka = false;
        }
        session()->flash('status', "Paket {$paket->nama} dihapus.");
    }

    public function batal(): void
    {
        $this->resetForm();
        $this->formTerbuka = false;
    }

    private function resetForm(): void
    {
        $this->reset(['editingId', 'nama', 'kategori_id', 'deskripsi', 'durasi_hari', 'durasi_malam', 'harga', 'min_peserta', 'maks_peserta', 'status', 'destinasi_ids']);
        $this->resetValidation();
    }

    /** Slug unik per mitra (sesuai unique [tenant_id, slug]). */
    private function slugUnik(string $nama): string
    {
        $dasar = Str::slug($nama) ?: 'paket';
        $slug = $dasar;
        $i = 1;

        while ($this->milikku()->where('slug', $slug)->exists()) {
            $slug = $dasar . '-' . ++$i;
        }

        return $slug;
    }
}; ?>

<div>
    @include('mitra::partials.kelola-nav', ['menuAktif' => 'mitra.kelola.paket'])

    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-bold text-gray-900">Paket Wisata</h1>
        <button type="button" wire:click="tambah" data-test="tambah-paket"
            class="rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white text-sm font-medium px-4 py-2 cursor-pointer">
            + Tambah Paket
        </button>
    </div>

    @if ($this->destinasiSaya->isEmpty())
        <div class="mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-sm px-4 py-3">
            Destinasi Anda belum ditautkan ke akun mitra, jadi paket belum bisa dibuat. Hubungi admin.
        </div>
    @endif

    @if ($formTerbuka)
        <form wire:submit="simpan" class="mb-8 space-y-4 rounded-xl bg-white border border-gray-200 p-6"
            data-test="form-paket">
            <h2 class="font-semibold text-gray-900">{{ $editingId ? 'Ubah Paket' : 'Paket Baru' }}</h2>

            <x-explore.field label="Nama Paket" name="nama" wire:model="nama" required />

            <div>
                <label for="kategori_id" class="block text-sm text-gray-600 mb-1">Kategori</label>
                <select id="kategori_id" wire:model="kategori_id"
                    class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
                    <option value="">— Tanpa kategori —</option>
                    @foreach ($this->daftarKategori as $k)
                        <option value="{{ $k->id }}">{{ $k->nama }}</option>
                    @endforeach
                </select>
                @error('kategori_id')
                    <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <x-explore.field label="Deskripsi" name="deskripsi" type="textarea" wire:model="deskripsi" />

            <div class="grid gap-4 sm:grid-cols-2">
                <x-explore.field label="Durasi (hari)" name="durasi_hari" type="number" min="1"
                    wire:model="durasi_hari" required />
                <x-explore.field label="Durasi (malam)" name="durasi_malam" type="number" min="0"
                    wire:model="durasi_malam" required />
                <x-explore.field label="Harga per peserta (Rp)" name="harga" type="number" min="0"
                    wire:model="harga" required />
                <div>
                    <label for="status" class="block text-sm text-gray-600 mb-1">Status</label>
                    <select id="status" wire:model="status"
                        class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">
                        <option value="aktif">Aktif</option>
                        <option value="nonaktif">Nonaktif</option>
                    </select>
                </div>
                <x-explore.field label="Minimal peserta" name="min_peserta" type="number" min="1"
                    wire:model="min_peserta" required />
                <x-explore.field label="Maksimal peserta (opsional)" name="maks_peserta" type="number" min="1"
                    wire:model="maks_peserta" />
            </div>

            @if ($this->destinasiSaya->count() === 1)
                <p class="text-sm text-gray-600">
                    Destinasi: <span class="font-medium text-gray-900">{{ $this->destinasiSaya->first()->nama }}</span>
                </p>
            @elseif ($this->destinasiSaya->count() > 1)
                <fieldset>
                    <legend class="block text-sm text-gray-600 mb-1">Destinasi dalam paket (urut sesuai pilihan)
                    </legend>
                    <div
                        class="grid gap-2 sm:grid-cols-2 rounded-lg border {{ $errors->has('destinasi_ids') ? 'border-red-400' : 'border-gray-300' }} p-3">
                        @foreach ($this->destinasiSaya as $d)
                            <label class="flex items-center gap-2 text-sm">
                                <input type="checkbox" value="{{ $d->id }}" wire:model="destinasi_ids"
                                    class="rounded border-gray-300">
                                {{ $d->nama }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endif
            @error('destinasi_ids')
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @enderror
            @error('destinasi_ids.*')
                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
            @enderror

            <div class="flex gap-3">
                <x-explore.button class="!w-auto px-6" wire:loading.attr="disabled"
                    wire:target="simpan">Simpan</x-explore.button>
                <button type="button" wire:click="batal"
                    class="text-sm text-gray-600 hover:underline cursor-pointer">Batal</button>
            </div>
        </form>
    @endif

    <input type="search" wire:model.live.debounce.300ms="search" placeholder="Cari nama paket…"
        class="mb-4 w-full sm:w-72 rounded-lg border border-gray-300 px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-emerald-500">

    <div class="overflow-x-auto rounded-xl bg-white border border-gray-200">
        <table class="w-full text-sm">
            <thead class="bg-gray-50 text-left text-gray-500">
                <tr>
                    <th class="px-4 py-3">Paket</th>
                    <th class="px-4 py-3">Durasi</th>
                    <th class="px-4 py-3">Harga</th>
                    <th class="px-4 py-3">Destinasi</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($this->daftarPaket as $p)
                    <tr wire:key="paket-{{ $p->id }}">
                        <td class="px-4 py-3">
                            <p class="font-medium text-gray-900">{{ $p->nama }}</p>
                            <p class="text-xs text-gray-500">{{ $p->kategori?->nama ?? 'Tanpa kategori' }}</p>
                        </td>
                        <td class="px-4 py-3">{{ $p->durasi_hari }}H{{ $p->durasi_malam }}M</td>
                        <td class="px-4 py-3">Rp {{ number_format($p->harga, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $p->destinasi->pluck('nama')->join(', ') ?: '—' }}</td>
                        <td class="px-4 py-3">
                            <span
                                class="text-xs px-2 py-0.5 rounded-full {{ $p->status === 'aktif' ? 'bg-emerald-100 text-emerald-700' : 'bg-gray-100 text-gray-600' }}">{{ $p->status }}</span>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('mitra.kelola.jadwal', ['paket' => $p->id]) }}" wire:navigate
                                class="mr-3 text-gray-600 hover:underline" data-test="jadwal-link">Jadwal</a>
                            <button type="button" wire:click="edit({{ $p->id }})"
                                class="text-emerald-700 hover:underline cursor-pointer">Ubah</button>
                            <button type="button" wire:click="hapus({{ $p->id }})"
                                wire:confirm="Hapus paket {{ $p->nama }}?"
                                class="ml-3 text-red-600 hover:underline cursor-pointer">Hapus</button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-gray-500">Belum ada paket wisata.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $this->daftarPaket->links() }}</div>
</div>
