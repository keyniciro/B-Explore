<?php

namespace Tests\Feature\Mitra;

use App\Models\JadwalPaket;
use App\Models\Mitra;
use App\Models\PaketWisata;
use App\Models\User;
use App\Modules\Wisatawan\Services\TouristCartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Mitra mengatur jadwal keberangkatan & kuota paket miliknya.
 * Jalankan: php artisan test --filter=JadwalPaketTest
 */
class JadwalPaketTest extends TestCase
{
    use RefreshDatabase;

    private int $urut = 0;

    private function mitra(string $status = 'aktif'): User
    {
        $n = ++$this->urut;

        $mitra = Mitra::unguarded(fn () => Mitra::create([
            'nama' => "Mitra {$n}", 'slug' => "mitra-{$n}", 'email' => "m{$n}@mitra.test", 'status' => $status,
        ]));

        $user = User::factory()->create();
        $user->forceFill(['role' => User::ROLE_MITRA, 'tenant_id' => $mitra->id])->save();

        return $user;
    }

    private function paketUntuk(User $pemilik, string $nama = 'Paket Uji'): PaketWisata
    {
        $paket = new PaketWisata;
        $paket->forceFill([
            'tenant_id' => $pemilik->tenant_id, 'nama' => $nama, 'slug' => str($nama)->slug().'-'.++$this->urut,
            'harga' => 100000, 'durasi_hari' => 1, 'durasi_malam' => 0, 'min_peserta' => 1, 'status' => 'aktif',
        ])->save();

        return $paket;
    }

    private function jadwal(PaketWisata $paket, int $hariKeDepan, int $kuota = 10, int $terisi = 0, string $status = 'dibuka'): JadwalPaket
    {
        $jadwal = new JadwalPaket;
        $jadwal->forceFill([
            'paket_id' => $paket->id, 'tanggal_berangkat' => now()->addDays($hariKeDepan)->toDateString(),
            'kuota' => $kuota, 'kuota_terisi' => $terisi, 'status' => $status,
        ])->save();

        return $jadwal;
    }

    // ---------- akses ----------

    public function test_hanya_mitra_aktif_boleh_membuka_halaman(): void
    {
        $this->get(route('mitra.kelola.jadwal'))->assertRedirect(route('mitra.login'));

        $this->actingAs(User::factory()->create())->get(route('mitra.kelola.jadwal'))->assertForbidden();
        $this->actingAs($this->mitra('nonaktif'))->get(route('mitra.kelola.jadwal'))->assertForbidden();

        $this->actingAs($this->mitra())->get(route('mitra.kelola.jadwal'))->assertOk()->assertSee('Jadwal');
    }

    public function test_mitra_tanpa_paket_diminta_membuat_paket_dulu(): void
    {
        Livewire::actingAs($this->mitra())->test('mitra::jadwal')
            ->assertSee('belum punya paket wisata');
    }

    // ---------- tambah / ubah ----------

    public function test_mitra_menambah_jadwal_dengan_kuota(): void
    {
        $user = $this->mitra();
        $paket = $this->paketUntuk($user);
        $tanggal = now()->addDays(10)->toDateString();

        Livewire::actingAs($user)->test('mitra::jadwal')
            ->assertSet('paketId', $paket->id)
            ->call('tambah')
            ->set('tanggal_berangkat', $tanggal)->set('kuota', 15)
            ->call('simpan')->assertHasNoErrors();

        $jadwal = JadwalPaket::query()->where('paket_id', $paket->id)->firstOrFail();
        $this->assertSame($tanggal, $jadwal->tanggal_berangkat->toDateString());
        $this->assertSame(15, $jadwal->kuota);
        $this->assertSame(0, $jadwal->kuota_terisi);
        $this->assertSame('dibuka', $jadwal->status);
    }

    public function test_validasi_tanggal_lampau_kuota_dan_tanggal_kembar(): void
    {
        $user = $this->mitra();
        $paket = $this->paketUntuk($user);
        $ada = $this->jadwal($paket, 5);

        $komponen = Livewire::actingAs($user)->test('mitra::jadwal')->call('tambah');

        $komponen->set('tanggal_berangkat', now()->subDay()->toDateString())->set('kuota', 5)
            ->call('simpan')->assertHasErrors(['tanggal_berangkat']);

        $komponen->set('tanggal_berangkat', now()->addDays(3)->toDateString())->set('kuota', 0)
            ->call('simpan')->assertHasErrors(['kuota']);

        $komponen->set('tanggal_berangkat', $ada->tanggal_berangkat->toDateString())->set('kuota', 5)
            ->call('simpan')->assertHasErrors(['tanggal_berangkat']);

        $this->assertSame(1, JadwalPaket::query()->count());
    }

    public function test_kuota_tidak_boleh_kurang_dari_peserta_yang_sudah_memesan(): void
    {
        $user = $this->mitra();
        $jadwal = $this->jadwal($this->paketUntuk($user), 7, kuota: 10, terisi: 6);

        Livewire::actingAs($user)->test('mitra::jadwal')
            ->call('edit', $jadwal->id)
            ->set('kuota', 5)->call('simpan')->assertHasErrors(['kuota']);

        $this->assertSame(10, $jadwal->fresh()->kuota);
    }

    public function test_status_penuh_diatur_otomatis_mengikuti_kuota(): void
    {
        $user = $this->mitra();
        $jadwal = $this->jadwal($this->paketUntuk($user), 7, kuota: 10, terisi: 6);

        $komponen = Livewire::actingAs($user)->test('mitra::jadwal');

        // kuota diturunkan tepat ke jumlah terisi => penuh
        $komponen->call('edit', $jadwal->id)->set('kuota', 6)->call('simpan')->assertHasNoErrors();
        $this->assertSame('penuh', $jadwal->fresh()->status);

        // kuota dinaikkan lagi => dibuka kembali
        $komponen->call('edit', $jadwal->id)->set('kuota', 12)->call('simpan')->assertHasNoErrors();
        $this->assertSame('dibuka', $jadwal->fresh()->status);
    }

    public function test_tutup_dan_buka_kembali_jadwal(): void
    {
        $user = $this->mitra();
        $jadwal = $this->jadwal($this->paketUntuk($user), 7);

        $komponen = Livewire::actingAs($user)->test('mitra::jadwal');

        $komponen->call('alihkanStatus', $jadwal->id);
        $this->assertSame('ditutup', $jadwal->fresh()->status);

        $komponen->call('alihkanStatus', $jadwal->id);
        $this->assertSame('dibuka', $jadwal->fresh()->status);
    }

    // ---------- hapus ----------

    public function test_jadwal_kosong_boleh_dihapus_tetapi_yang_sudah_ada_pemesan_tidak(): void
    {
        $user = $this->mitra();
        $paket = $this->paketUntuk($user);
        $kosong = $this->jadwal($paket, 5);
        $terpakai = $this->jadwal($paket, 6, kuota: 10, terisi: 2);

        $komponen = Livewire::actingAs($user)->test('mitra::jadwal');

        $komponen->call('hapus', $kosong->id);
        $this->assertNull(JadwalPaket::query()->find($kosong->id));

        $komponen->call('hapus', $terpakai->id)->assertSee('sudah punya pemesan');
        $this->assertNotNull(JadwalPaket::query()->find($terpakai->id));
    }

    // ---------- isolasi antar mitra ----------

    public function test_mitra_tidak_bisa_mengakses_paket_atau_jadwal_mitra_lain(): void
    {
        $user = $this->mitra();
        $this->paketUntuk($user);

        $lain = $this->mitra();
        $paketLain = $this->paketUntuk($lain, 'Paket Lain');
        $jadwalLain = $this->jadwal($paketLain, 5);

        // paketId dari URL milik mitra lain diabaikan: dialihkan ke paket milik sendiri
        Livewire::actingAs($user)->withQueryParams(['paket' => $paketLain->id])->test('mitra::jadwal')
            ->assertSet('paketId', PaketWisata::query()->where('tenant_id', $user->tenant_id)->value('id'))
            ->assertDontSee('Paket Lain');

        // paketId dipaksa lewat klien ke paket mitra lain => 404, tidak ada perubahan
        Livewire::actingAs($user)->test('mitra::jadwal')
            ->set('paketId', $paketLain->id)
            ->call('tambah')->assertNotFound();

        Livewire::actingAs($user)->test('mitra::jadwal')
            ->set('paketId', $paketLain->id)
            ->call('hapus', $jadwalLain->id)->assertNotFound();

        $this->assertNotNull(JadwalPaket::query()->find($jadwalLain->id));
    }

    // ---------- dampak ke wisatawan ----------

    public function test_wisatawan_hanya_bisa_memesan_tanggal_berjadwal_dan_masih_ada_kuota(): void
    {
        $pemilik = $this->mitra();
        $paket = $this->paketUntuk($pemilik);
        $buka = $this->jadwal($paket, 5, kuota: 3);
        $tutup = $this->jadwal($paket, 6, kuota: 3, status: 'ditutup');

        $wisatawan = User::factory()->create();
        $cart = app(TouristCartService::class);

        // tanggal berjadwal & kuota cukup: boleh
        $cart->add($wisatawan, 'package', $paket->id, 2, $buka->tanggal_berangkat->toDateString());

        // melebihi sisa kuota: ditolak
        $this->expectException(InvalidArgumentException::class);
        $cart->add($wisatawan, 'package', $paket->id, 4, $buka->tanggal_berangkat->toDateString());
    }

    public function test_wisatawan_tidak_bisa_memesan_jadwal_ditutup_atau_tanggal_tanpa_jadwal(): void
    {
        $pemilik = $this->mitra();
        $paket = $this->paketUntuk($pemilik);
        $this->jadwal($paket, 5);
        $tutup = $this->jadwal($paket, 6, status: 'ditutup');

        $wisatawan = User::factory()->create();
        $cart = app(TouristCartService::class);

        $gagal = 0;
        foreach ([$tutup->tanggal_berangkat->toDateString(), now()->addDays(20)->toDateString()] as $tanggal) {
            try {
                $cart->add($wisatawan, 'package', $paket->id, 1, $tanggal);
            } catch (InvalidArgumentException) {
                $gagal++;
            }
        }

        $this->assertSame(2, $gagal);
    }
}
