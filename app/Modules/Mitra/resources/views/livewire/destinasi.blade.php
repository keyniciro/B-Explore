<?php

use App\Models\Destinasi;
use App\Models\GambarDestinasi;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts::portal'), Title('Destinasi')] class extends Component {
    use WithFileUploads;
    use \App\Support\Tenancy\IsiMitraContext;

    public ?int $editingId = null;
    public bool $formTerbuka = false;
    public string $nama = '';
    public string $alamat = '';
    public string $deskripsi = '';
    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $foto = null;

    private function mitraId(): int
    {
        return (int) Auth::user()->tenant_id;
    }

    /** Milik sendiri, atau tanpa pemilik dan hanya tertaut ke mitra ini. Destinasi bersama tidak boleh diubah. */
    private function milikku()
    {
        $id = $this->mitraId();
        $tautan = fn (string $op) => DB::table('mitra_destinasi')->where('mitra_id', $op, $id)->select('destinasi_id');

        return Destinasi::query()->where(fn ($q) => $q->where('tenant_id', $id)
            ->orWhere(fn ($q) => $q->whereNull('tenant_id')
                ->whereIn('id', $tautan('='))
                ->whereNotIn('id', $tautan('!='))));
    }

    public function daftar()
    {
        return $this->milikku()->with('gambar')->get();
    }

    public function tambah(): void
    {
        abort_if($this->milikku()->exists(), 403); // satu mitra satu destinasi
        $this->reset('editingId', 'nama', 'alamat', 'deskripsi', 'foto');
        $this->formTerbuka = true;
    }

    public function edit(int $id): void
    {
        $d = $this->milikku()->findOrFail($id);
        $this->editingId = $d->id;
        $this->nama = $d->nama;
        $this->alamat = $d->alamat ?? '';
        $this->deskripsi = $d->deskripsi ?? '';
        $this->foto = null;
        $this->formTerbuka = true;
        $this->resetErrorBag();
    }

    public function simpan(): void
    {
        $data = $this->validate([
            'nama' => ['required', 'string', 'max:150'],
            'alamat' => ['nullable', 'string', 'max:255'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
            'foto' => ['nullable', 'image', 'max:2048'],
        ]);
        unset($data['foto']);

        DB::transaction(function () use ($data): void {
            if ($this->editingId) {
                $d = $this->milikku()->findOrFail($this->editingId);
                $d->update($data);
            } else {
                abort_if($this->milikku()->exists(), 403);
                $d = Destinasi::create($data + [
                    'tenant_id' => $this->mitraId(),
                    'slug' => (Str::slug($data['nama']) ?: 'destinasi').'-'.Str::lower(Str::random(6)),
                    'status' => Destinasi::STATUS_AKTIF,
                ]);
                DB::table('mitra_destinasi')->insert(['mitra_id' => $this->mitraId(), 'destinasi_id' => $d->id, 'created_at' => now(), 'updated_at' => now()]);
            }

            if ($this->foto) {
                $d->gambar()->update(['is_sampul' => false]);
                $d->gambar()->create(['path' => $this->foto->store('destinasi', 'public'), 'urutan' => 0, 'is_sampul' => true]);
            }
        });

        $this->reset('editingId', 'formTerbuka', 'foto');
    }

    private function fotoMilikku(int $id): GambarDestinasi
    {
        return GambarDestinasi::whereIn('destinasi_id', $this->milikku()->select('id'))->findOrFail($id);
    }

    public function jadikanSampul(int $id): void
    {
        $g = $this->fotoMilikku($id);
        GambarDestinasi::where('destinasi_id', $g->destinasi_id)->update(['is_sampul' => false]);
        $g->update(['is_sampul' => true]);
    }

    public function hapusFoto(int $id): void
    {
        $g = $this->fotoMilikku($id);

        if (! str_starts_with($g->path, 'http')) {
            Storage::disk('public')->delete($g->path);
        }

        $g->delete();
    }
}; ?>

<div>
    @include('mitra::partials.kelola-nav', ['menuAktif' => 'mitra.destinasi'])

    <h1 class="mb-4 text-2xl font-bold text-gray-900">Destinasi</h1>

    @php($daftar = $this->daftar())

    @if ($daftar->isEmpty() && ! $formTerbuka)
        <p class="mb-3 text-sm text-gray-600">Belum ada destinasi yang bisa Anda kelola.</p>
        <button type="button" wire:click="tambah" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-medium text-white">+ Tambah Destinasi</button>
    @endif

    @if ($formTerbuka)
        <form wire:submit="simpan" class="mb-6 space-y-4 rounded-xl border border-gray-200 bg-white p-6">
            <x-explore.field label="Nama Destinasi" name="nama" wire:model="nama" required />
            <x-explore.field label="Alamat" name="alamat" type="textarea" wire:model="alamat" />
            <x-explore.field label="Deskripsi" name="deskripsi" type="textarea" wire:model="deskripsi" />

            <div>
                <label class="mb-1 block text-sm text-gray-600">Foto baru (otomatis jadi sampul, maks 2 MB)</label>
                <input type="file" wire:model="foto" accept="image/*" class="block w-full text-sm">
                @error('foto') <p class="text-xs text-red-600">{{ $message }}</p> @enderror
            </div>

            <div class="flex gap-3">
                <button type="submit" wire:loading.attr="disabled" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-medium text-white">Simpan</button>
                <button type="button" wire:click="$set('formTerbuka', false)" class="text-sm text-gray-500">Batal</button>
            </div>
        </form>
    @endif

    @foreach ($daftar as $d)
        <div wire:key="d-{{ $d->id }}" class="mb-4 rounded-xl border border-gray-200 bg-white p-6">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <h2 class="font-semibold text-gray-900">{{ $d->nama }}</h2>
                    <p class="text-sm text-gray-500">{{ $d->alamat }}</p>
                    <p class="mt-2 text-sm text-gray-700">{{ $d->deskripsi }}</p>
                </div>
                <button type="button" wire:click="edit({{ $d->id }})" class="text-sm font-medium text-emerald-700">Ubah</button>
            </div>

            <div class="mt-4 flex flex-wrap gap-4">
                @foreach ($d->gambar as $g)
                    <div wire:key="g-{{ $g->id }}" class="w-40 text-xs">
                        <img src="{{ $g->url() }}" alt="Foto {{ $d->nama }}" class="h-28 w-40 rounded-lg object-cover">
                        <div class="mt-1 flex justify-between">
                            @if ($g->is_sampul)
                                <span class="font-medium text-emerald-700">Sampul</span>
                            @else
                                <button type="button" wire:click="jadikanSampul({{ $g->id }})" class="text-emerald-700">Jadikan sampul</button>
                            @endif
                            <button type="button" wire:click="hapusFoto({{ $g->id }})" wire:confirm="Hapus foto ini?" class="text-red-600">Hapus</button>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach
</div>