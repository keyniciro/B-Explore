<?php

use App\Models\Destinasi;
use App\Models\GambarDestinasi;
use App\Models\Mitra;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts::auth', ['lebar' => 'max-w-2xl']), Title('Daftar Mitra')] class extends Component {
    use WithFileUploads;

    public string $nama = '';
    public string $email = '';
    public string $telepon = '';
    public string $alamat = '';
    public string $deskripsi = '';
    /** Foto profil mitra (kolom mitra.logo) -> tampil di ikon profil. */
    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $logo = null;
    /** Foto destinasi -> gambar_destinasi (sampul kartu destinasi). */
    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $fotoDestinasi = null;

    public function mount()
    {
        /** @var User $user */
        $user = Auth::user();

        // Mitra aktif: langsung ke portal mitra.
        if ($user->hasRole(User::ROLE_MITRA)) {
            return $this->redirectRoute('mitra.dashboard');
        }

        // Sudah mendaftar tetapi belum aktif (pending/ditolak/nonaktif): portal mitra masih
        // terkunci (403), jadi arahkan ke dashboard wisatawan yang menampilkan statusnya.
        if ($user->role === User::ROLE_MITRA) {
            return $this->redirectRoute('dashboard');
        }
    }

    public function simpan(): void
    {
        $user = Auth::user();

        // Route sudah dijaga, tetapi aksi Livewire adalah endpoint tersendiri: periksa ulang.
        // Yang boleh mendaftar HANYA wisatawan murni; akun yang sudah mitra tidak boleh
        // membuat mitra kedua.
        abort_unless($user?->role === User::ROLE_WISATAWAN, 403);

        $data = $this->validate([
            'nama' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:mitra,email'],
            'telepon' => ['nullable', 'string', 'max:20'],
            'alamat' => ['nullable', 'string', 'max:1000'],
            'deskripsi' => ['nullable', 'string', 'max:2000'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'fotoDestinasi' => ['nullable', 'image', 'max:2048'],
        ], [], [
            'logo' => 'foto profil',
            'fotoDestinasi' => 'foto destinasi',
        ]);

        DB::transaction(function () use ($data, $user): void {
            // Kunci baris user & cek ulang: cegah dua klik/tab menghasilkan dua mitra.
            $terkini = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($terkini->role === User::ROLE_WISATAWAN, 403);

            $mitra = Mitra::create([
                'nama' => $data['nama'],
                'slug' => $this->uniqueSlug($data['nama']),
                'email' => $data['email'],
                'telepon' => $data['telepon'] ?: null,
                'alamat' => $data['alamat'] ?: null,
                'deskripsi' => $data['deskripsi'] ?: null,
                'logo' => $this->logo?->store('mitra-logo', 'public'),
                // status ('pending') dan persentase_komisi (10%) memakai default migrasi.
            ]);

            // Satu mitra = satu destinasi. Nonaktif dulu: baru tampil di katalog setelah
            // admin menyetujui mitra (lihat VerifikasiMitra::setujui).
            $destinasi = Destinasi::create([
                'tenant_id' => $mitra->id,
                'nama' => $data['nama'],
                'slug' => $this->uniqueSlugDestinasi($data['nama']),
                'deskripsi' => $data['deskripsi'] ?: null,
                'alamat' => $data['alamat'] ?: null,
                'status' => Destinasi::STATUS_NONAKTIF,
            ]);

            // Tautkan mitra -> destinasi. Halaman Paket & Tiket membaca tabel ini;
            // tanpa baris ini dropdown destinasi mitra baru kosong.
            DB::table('mitra_destinasi')->insert([
                'mitra_id' => $mitra->id,
                'destinasi_id' => $destinasi->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if ($this->fotoDestinasi) {
                GambarDestinasi::create([
                    'destinasi_id' => $destinasi->id,
                    'path' => $this->fotoDestinasi->store('destinasi', 'public'),
                    'urutan' => 0,
                    'is_sampul' => true,
                ]);
            }

            // role & tenant_id tidak fillable: diisi server dengan forceFill, bukan dari input.
            $terkini->forceFill([
                'role' => User::ROLE_MITRA,
                'tenant_id' => $mitra->id,
            ])->save();
        });

        // Status mitra awalnya "pending": portal mitra baru terbuka setelah admin menyetujui,
        // jadi pemohon dikembalikan ke dashboard wisatawan (bukan ke /mitra/dashboard = 403).
        session()->flash('status', 'Pendaftaran mitra terkirim. Mohon tunggu verifikasi admin. Tombol "Kelola Mitra" akan muncul otomatis setelah disetujui.');

        $this->redirectRoute('dashboard');
    }

    private function uniqueSlug(string $nama): string
    {
        $base = Str::slug($nama) ?: 'mitra';
        $slug = $base;
        $i = 1;

        while (Mitra::where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }

    private function uniqueSlugDestinasi(string $nama): string
    {
        $base = Str::slug($nama) ?: 'destinasi';
        $slug = $base;
        $i = 1;

        while (Destinasi::where('slug', $slug)->exists()) {
            $slug = $base.'-'.(++$i);
        }

        return $slug;
    }
}; ?>

<div>
    <h2 class="text-xl font-semibold text-center text-gray-900 mb-1">Daftar Jadi Mitra</h2>
    <p class="text-center text-sm text-gray-500 mb-6">
        Isi data usaha Anda. Nama, alamat, deskripsi, dan foto destinasi akan tampil sebagai kartu destinasi setelah disetujui admin. Akun Anda tetap bisa dipakai belanja seperti biasa.
    </p>

    <form wire:submit="simpan" class="space-y-5">
        <x-explore.field label="Nama Mitra / Usaha" name="nama" wire:model="nama" required autofocus />
        <x-explore.field label="Email Mitra" name="email" type="email" wire:model="email" required />
        <x-explore.field label="Telepon" name="telepon" wire:model="telepon" />
        <x-explore.field label="Alamat" name="alamat" type="textarea" wire:model="alamat" />
        <x-explore.field label="Deskripsi" name="deskripsi" type="textarea" wire:model="deskripsi" />

        {{-- Foto destinasi: sampul kartu destinasi di dashboard wisatawan --}}
                <div class="rounded-2xl border p-5 shadow-sm {{ $errors->has('fotoDestinasi') ? 'border-red-300 bg-red-50' : 'border-emerald-200 bg-gradient-to-br from-emerald-50 via-white to-emerald-50/40' }}">
            <div class="flex items-center gap-3">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3" y="3" width="18" height="18" rx="2"></rect>
                        <circle cx="9" cy="9" r="2"></circle>
                        <path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21"></path>
                    </svg>
                </span>
                <label for="fotoDestinasi" class="block text-base font-bold text-emerald-900">Foto Destinasi</label>
            </div>
            <p class="mt-2 text-sm text-slate-600">
                Unggah foto terbaik destinasi Anda. Foto ini menjadi gambar utama kartu destinasi yang dilihat wisatawan.
            </p>

            @if ($fotoDestinasi && $fotoDestinasi->isPreviewable())
                <img src="{{ $fotoDestinasi->temporaryUrl() }}" alt="Pratinjau foto destinasi"
                    class="mt-4 h-48 w-full rounded-lg object-cover">
            @endif

            <input id="fotoDestinasi" name="fotoDestinasi" type="file" accept="image/*" wire:model="fotoDestinasi"
                class="mt-4 block w-full cursor-pointer text-sm text-emerald-900 file:mr-4 file:cursor-pointer file:rounded-lg file:border-0 file:bg-emerald-700 file:px-4 file:py-2 file:text-sm file:font-semibold file:text-white hover:file:bg-emerald-800">

            <p class="mt-2 text-xs text-emerald-800/70">Format gambar (JPG, PNG, WebP), maksimal 2 MB.</p>

            <div wire:loading wire:target="fotoDestinasi" class="mt-2 text-xs font-medium text-emerald-700">Mengunggah foto…</div>

            @error('fotoDestinasi')
                <p class="mt-2 text-xs font-medium text-red-600">{{ $message }}</p>
            @enderror
        </div>

                {{-- Foto profil: tampil di ikon profil mitra --}}
        <div class="rounded-2xl border p-4 {{ $errors->has('logo') ? 'border-red-300 bg-red-50' : 'border-emerald-100 bg-emerald-50/50' }}">
            <label for="logo" class="block text-sm font-semibold text-emerald-800">
                Foto Profil <span class="font-normal text-emerald-700/70">(opsional, tampil di ikon profil Anda)</span>
            </label>

            <input id="logo" name="logo" type="file" accept="image/*" wire:model="logo"
                class="mt-3 block w-full cursor-pointer text-sm text-slate-600 file:mr-4 file:cursor-pointer file:rounded-lg file:border file:border-slate-300 file:bg-white file:px-4 file:py-2 file:text-sm file:font-medium file:text-slate-700 hover:file:bg-slate-50">

            <div wire:loading wire:target="logo" class="mt-2 text-xs font-medium text-slate-500">Mengunggah foto…</div>

            @error('logo')
                <p class="mt-2 text-xs font-medium text-red-600">{{ $message }}</p>
            @enderror
        </div>

        <x-explore.button wire:loading.attr="disabled" wire:target="simpan,logo,fotoDestinasi" data-test="daftar-mitra-button">
            <span wire:loading.remove wire:target="simpan">Daftar Mitra</span>
            <span wire:loading wire:target="simpan">Menyimpan…</span>
        </x-explore.button>
    </form>

    <p class="mt-5 text-center text-sm text-gray-500">
        <a href="{{ route('dashboard') }}" class="text-emerald-600 hover:underline">← Kembali ke dashboard</a>
    </p>
</div>