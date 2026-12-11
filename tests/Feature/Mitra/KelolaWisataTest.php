<?php

namespace Tests\Feature\Mitra;

use App\Models\Destinasi;
use App\Models\JenisTiket;
use App\Models\Mitra;
use App\Models\PaketWisata;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Mitra mengelola paket wisata & jenis tiket miliknya sendiri (1 mitra 1 destinasi).
 * Jalankan: php artisan test --filter=KelolaWisataTest
 */
class KelolaWisataTest extends TestCase
{
    use RefreshDatabase;

    private int $urut = 0;

    /** Mitra + pemilik; $destinasi = jumlah destinasi yang ditautkan (default 1 sesuai proses bisnis). */
    private function mitra(string $status = 'aktif', int $destinasi = 1): User
    {
        $n = ++$this->urut;

        $mitra = Mitra::unguarded(fn () => Mitra::create([
            'nama' => "Mitra {$n}", 'slug' => "mitra-{$n}", 'email' => "m{$n}@mitra.test", 'status' => $status,
        ]));

        $user = User::factory()->create();
        $user->forceFill(['role' => User::ROLE_MITRA, 'tenant_id' => $mitra->id])->save();

        for ($i = 1; $i <= $destinasi; $i++) {
            $this->tautkan($mitra, $this->destinasi("Destinasi {$n}-{$i}"));
        }

        return $user;
    }

    private function destinasi(string $nama, string $status = 'aktif'): Destinasi
    {
        return Destinasi::unguarded(fn () => Destinasi::create([
            'nama' => $nama, 'slug' => str($nama)->slug().'-'.++$this->urut, 'status' => $status,
        ]));
    }

    private function tautkan(Mitra $mitra, Destinasi $destinasi): void
    {
        DB::table('mitra_destinasi')->insert([
            'mitra_id' => $mitra->id, 'destinasi_id' => $destinasi->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function destinasiDari(User $pemilik): Destinasi
    {
        return Destinasi::query()
            ->whereIn('id', DB::table('mitra_destinasi')->where('mitra_id', $pemilik->tenant_id)->select('destinasi_id'))
            ->firstOrFail();
    }

    private function paketUntuk(User $pemilik, string $nama): PaketWisata
    {
        $paket = new PaketWisata;
        $paket->forceFill([
            'tenant_id' => $pemilik->tenant_id, 'nama' => $nama, 'slug' => str($nama)->slug(),
            'harga' => 100000, 'durasi_hari' => 1, 'durasi_malam' => 0, 'min_peserta' => 1, 'status' => 'aktif',
        ])->save();

        return $paket;
    }

    private function tiketUntuk(User $pemilik, string $nama): JenisTiket
    {
        $tiket = new JenisTiket;
        $tiket->forceFill([
            'tenant_id' => $pemilik->tenant_id, 'destinasi_id' => $this->destinasiDari($pemilik)->id,
            'nama' => $nama, 'harga' => 25000, 'status' => 'aktif',
        ])->save();

        return $tiket;
    }

    // ---------- akses ----------

    public function test_tamu_wisatawan_dan_mitra_tidak_aktif_ditolak(): void
    {
        $this->get(route('mitra.kelola.paket'))->assertRedirect(route('mitra.login'));

        $this->actingAs(User::factory()->create())->get(route('mitra.kelola.paket'))->assertForbidden();
        $this->actingAs($this->mitra('nonaktif'))->get(route('mitra.kelola.tiket'))->assertForbidden();
        $this->actingAs($this->mitra('pending'))->get(route('mitra.kelola.tiket'))->assertForbidden();
    }

    public function test_mitra_aktif_dapat_membuka_halaman(): void
    {
        $user = $this->mitra();

        $this->actingAs($user)->get(route('mitra.kelola.paket'))->assertOk()->assertSee('Paket Wisata');
        $this->actingAs($user)->get(route('mitra.kelola.tiket'))->assertOk()->assertSee('Jenis Tiket');
    }

    // ---------- paket ----------

    public function test_mitra_membuat_paket_dan_destinasi_otomatis_dari_satu_destinasinya(): void
    {
        $user = $this->mitra();
        $milikku = $this->destinasiDari($user);

        // tidak mengirim destinasi sama sekali: otomatis memakai satu-satunya destinasi mitra
        Livewire::actingAs($user)->test('mitra::paket')
            ->call('tambah')
            ->assertSee($milikku->nama)
            ->set('nama', 'Open Trip Bromo')->set('harga', 350000)
            ->set('durasi_hari', 2)->set('durasi_malam', 1)->set('min_peserta', 2)
            ->call('simpan')->assertHasNoErrors();

        $paket = PaketWisata::query()->where('nama', 'Open Trip Bromo')->firstOrFail();
        $this->assertSame((int) $user->tenant_id, (int) $paket->tenant_id);
        $this->assertSame('open-trip-bromo', $paket->slug);
        $this->assertSame([$milikku->id], $paket->destinasi()->pluck('destinasi.id')->all());
    }

    public function test_tenant_id_selalu_dari_mitra_login(): void
    {
        $user = $this->mitra();
        $lain = $this->mitra();

        Livewire::actingAs($user)->test('mitra::paket')
            ->call('tambah')->set('nama', 'Paket Aman')->set('harga', 1000)
            ->call('simpan')->assertHasNoErrors();

        $paket = PaketWisata::query()->firstOrFail();
        $this->assertSame((int) $user->tenant_id, (int) $paket->tenant_id);
        $this->assertNotSame((int) $lain->tenant_id, (int) $paket->tenant_id);
    }

    public function test_validasi_harga_dan_mitra_tanpa_destinasi_tidak_bisa_membuat_paket(): void
    {
        $user = $this->mitra();

        Livewire::actingAs($user)->test('mitra::paket')
            ->call('tambah')->set('nama', 'Murah Sekali')->set('harga', -5)
            ->call('simpan')->assertHasErrors(['harga']);

        $tanpa = $this->mitra('aktif', 0);
        Livewire::actingAs($tanpa)->test('mitra::paket')
            ->call('tambah')->assertSee('belum ditautkan')
            ->set('nama', 'Tanpa Destinasi')->set('harga', 1000)
            ->call('simpan')->assertHasErrors(['destinasi_ids']);

        $this->assertSame(0, PaketWisata::query()->count());
    }

    public function test_destinasi_mitra_lain_ditolak_walau_id_dikirim_manual(): void
    {
        $user = $this->mitra(destinasi: 2);   // dua destinasi => memilih manual
        $lain = $this->mitra();
        $milikLain = $this->destinasiDari($lain);

        Livewire::actingAs($user)->test('mitra::paket')
            ->call('tambah')
            ->set('nama', 'Curang')->set('harga', 1000)->set('destinasi_ids', [$milikLain->id])
            ->call('simpan')->assertHasErrors(['destinasi_ids.0']);

        $this->assertSame(0, PaketWisata::query()->count());
    }

    public function test_slug_paket_unik_per_mitra(): void
    {
        $user = $this->mitra();

        foreach ([1, 2] as $_) {
            Livewire::actingAs($user)->test('mitra::paket')
                ->call('tambah')->set('nama', 'Paket Kembar')->set('harga', 1000)
                ->call('simpan')->assertHasNoErrors();
        }

        $this->assertEqualsCanonicalizing(['paket-kembar', 'paket-kembar-2'], PaketWisata::query()->pluck('slug')->all());

        // mitra lain boleh memakai slug yang sama
        Livewire::actingAs($this->mitra())->test('mitra::paket')
            ->call('tambah')->set('nama', 'Paket Kembar')->set('harga', 1000)
            ->call('simpan')->assertHasNoErrors();
        $this->assertSame(2, PaketWisata::query()->where('slug', 'paket-kembar')->count());
    }

    public function test_mitra_mengubah_dan_menghapus_paket_miliknya(): void
    {
        $user = $this->mitra();
        $paket = $this->paketUntuk($user, 'Paket Lama');

        Livewire::actingAs($user)->test('mitra::paket')
            ->call('edit', $paket->id)->assertSet('nama', 'Paket Lama')
            ->set('nama', 'Paket Baru')->set('harga', 500000)
            ->call('simpan')->assertHasNoErrors();

        $paket->refresh();
        $this->assertSame('Paket Baru', $paket->nama);
        $this->assertSame(500000, $paket->harga);
        $this->assertSame('paket-lama', $paket->slug);   // slug stabil saat nama berubah

        Livewire::actingAs($user)->test('mitra::paket')->call('hapus', $paket->id);
        $this->assertDatabaseMissing('paket_wisata', ['id' => $paket->id]);
    }

    public function test_mitra_tidak_bisa_melihat_mengubah_atau_menghapus_paket_mitra_lain(): void
    {
        $user = $this->mitra();
        $lain = $this->mitra();
        $milikLain = $this->paketUntuk($lain, 'Rahasia Mitra Lain');
        $this->paketUntuk($user, 'Paket Saya');

        Livewire::actingAs($user)->test('mitra::paket')
            ->assertSee('Paket Saya')->assertDontSee('Rahasia Mitra Lain');

        Livewire::actingAs($user)->test('mitra::paket')->call('edit', $milikLain->id)->assertNotFound();
        Livewire::actingAs($user)->test('mitra::paket')->call('hapus', $milikLain->id)->assertNotFound();

        $this->assertDatabaseHas('paket_wisata', ['id' => $milikLain->id, 'nama' => 'Rahasia Mitra Lain']);
    }

    // ---------- tiket ----------

    public function test_mitra_membuat_mengubah_dan_menghapus_tiket(): void
    {
        $user = $this->mitra();
        $milikku = $this->destinasiDari($user);

        Livewire::actingAs($user)->test('mitra::tiket')
            ->call('tambah')->assertSee($milikku->nama)
            ->set('nama', 'Tiket Dewasa')->set('harga', 30000)->set('kuota_harian', 100)
            ->set('berlaku_dari', '2026-12-01')->set('berlaku_sampai', '2026-12-31')
            ->call('simpan')->assertHasNoErrors();

        $tiket = JenisTiket::query()->firstOrFail();
        $this->assertSame((int) $user->tenant_id, (int) $tiket->tenant_id);
        $this->assertSame($milikku->id, $tiket->destinasi_id);   // otomatis destinasi mitra
        $this->assertSame(30000, $tiket->harga);

        Livewire::actingAs($user)->test('mitra::tiket')
            ->call('edit', $tiket->id)->set('harga', 35000)->set('status', 'nonaktif')
            ->call('simpan')->assertHasNoErrors();

        $tiket->refresh();
        $this->assertSame(35000, $tiket->harga);
        $this->assertSame('nonaktif', $tiket->status);

        Livewire::actingAs($user)->test('mitra::tiket')->call('hapus', $tiket->id);
        $this->assertDatabaseMissing('jenis_tiket', ['id' => $tiket->id]);
    }

    public function test_tiket_validasi_tanggal_dan_destinasi_mitra_lain_ditolak(): void
    {
        $user = $this->mitra(destinasi: 2);
        $lain = $this->mitra();
        $pilihan = $this->destinasiDari($lain);

        Livewire::actingAs($user)->test('mitra::tiket')
            ->call('tambah')
            ->set('destinasi_id', $pilihan->id)->set('nama', 'Curang')->set('harga', 1000)
            ->call('simpan')->assertHasErrors(['destinasi_id']);

        $sendiri = Destinasi::query()
            ->whereIn('id', DB::table('mitra_destinasi')->where('mitra_id', $user->tenant_id)->select('destinasi_id'))
            ->first();

        Livewire::actingAs($user)->test('mitra::tiket')
            ->call('tambah')
            ->set('destinasi_id', $sendiri->id)->set('nama', 'X')->set('harga', 1000)
            ->set('berlaku_dari', '2026-12-31')->set('berlaku_sampai', '2026-12-01')
            ->call('simpan')->assertHasErrors(['berlaku_sampai']);

        $this->assertSame(0, JenisTiket::query()->count());
    }

    public function test_mitra_tidak_bisa_mengakses_tiket_mitra_lain(): void
    {
        $user = $this->mitra();
        $lain = $this->mitra();
        $milikLain = $this->tiketUntuk($lain, 'Tiket Mitra Lain');

        Livewire::actingAs($user)->test('mitra::tiket')->assertDontSee('Tiket Mitra Lain');
        Livewire::actingAs($user)->test('mitra::tiket')->call('edit', $milikLain->id)->assertNotFound();
        Livewire::actingAs($user)->test('mitra::tiket')->call('hapus', $milikLain->id)->assertNotFound();

        $this->assertDatabaseHas('jenis_tiket', ['id' => $milikLain->id]);
    }

    public function test_aksi_livewire_ditolak_untuk_non_mitra(): void
    {
        Livewire::actingAs(User::factory()->create())->test('mitra::paket')->assertForbidden();
        Livewire::actingAs($this->mitra('nonaktif'))->test('mitra::tiket')->assertForbidden();
    }
}
