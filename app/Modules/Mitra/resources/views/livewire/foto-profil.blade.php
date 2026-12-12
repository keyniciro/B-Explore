<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;

new class extends Component {
    use WithFileUploads;

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $foto = null;

    public function simpan(): void
    {
        abort_unless(Auth::user()->hasRole(User::ROLE_MITRA), 403);
        $this->validate(['foto' => ['required', 'image', 'max:2048']]);

        $this->ganti($this->foto->store('mitra-logo', 'public'));
    }

    public function hapus(): void
    {
        abort_unless(Auth::user()->hasRole(User::ROLE_MITRA), 403);
        $this->ganti(null);
    }

    private function ganti(?string $path): void
    {
        $mitra = Auth::user()->mitra;

        if ($mitra->logo) {
            Storage::disk('public')->delete($mitra->logo);
        }

        $mitra->update(['logo' => $path]);
        $this->redirectRoute('profile.edit'); // agar ikon di navbar ikut berubah
    }
}; ?>

<div>
    @if (auth()->user()->hasRole('mitra'))
        <div class="my-6 space-y-3">
            <p class="font-medium text-gray-900">Foto Profil Mitra</p>

            @if (auth()->user()->mitra->logo)
                <img src="{{ asset('storage/'.auth()->user()->mitra->logo) }}" alt="Foto profil" class="h-20 w-20 rounded-full object-cover">
            @endif

            <label class="inline-block cursor-pointer rounded-lg border border-emerald-700 px-4 py-2 text-sm font-medium text-emerald-700 hover:bg-emerald-50">
                Pilih Foto Baru
                    <input type="file" wire:model="foto" accept="image/*" class="sr-only">
            </label>
        <p wire:loading wire:target="foto" class="text-sm text-gray-500">Sedang mengunggah foto...</p>
        @if ($foto)
            <p wire:loading.remove wire:target="foto" class="text-sm text-emerald-700">Foto baru sudah dipilih. Klik "Simpan Foto".</p>
        @endif
            @error('foto') <p class="text-xs text-red-600">{{ $message }}</p> @enderror

            <div class="flex gap-3">
                <button type="button" wire:click="simpan" wire:loading.attr="disabled" class="rounded-lg bg-emerald-700 px-4 py-2 text-sm font-medium text-white">Simpan Foto</button>
                @if (auth()->user()->mitra->logo)
                    <button type="button" wire:click="hapus" wire:confirm="Hapus foto profil?" class="text-sm text-red-600">Hapus</button>
                @endif
            </div>
        </div>
    @endif
</div>