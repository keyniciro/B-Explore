<?php

namespace Tests\Feature\Mitra;

use App\Models\Mitra;
use App\Models\Pesanan;
use App\Models\PesananMitra;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Isolasi data antar mitra di dashboard: pesanan masuk, centang loket, dan dompet.
 * Jalankan: php artisan test --filter=DashboardIsolasiTest
 */
class DashboardIsolasiTest extends TestCase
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

    /** Satu pesanan masuk untuk mitra $pemilik (subtotal 100.000, komisi 10.000). */
    private function pesananMasuk(User $pemilik, int $nominalDiterima = 90000, string $status = 'menunggu'): PesananMitra
    {
        $n = ++$this->urut;
        $pembeli = User::factory()->create();

        $pesanan = Pesanan::unguarded(fn () => Pesanan::create([
            'nomor_pesanan' => "BEX-TEST-{$n}",
            'pengguna_id' => $pembeli->id,
            'status' => Pesanan::STATUS_DIBAYAR,
            'subtotal' => 100000,
            'biaya_layanan' => 0,
            'total_bayar' => 100000,
            'dibayar_pada' => now(),
        ]));

        return PesananMitra::unguarded(fn () => PesananMitra::create([
            'pesanan_id' => $pesanan->id,
            'tenant_id' => $pemilik->tenant_id,
            'status' => $status,
            'subtotal' => 100000,
            'persentase_komisi_snapshot' => 10,
            'nominal_komisi' => 10000,
            'nominal_diterima_mitra' => $nominalDiterima,
        ]));
    }

    private function setSaldo(User $pemilik, int $saldo): void
    {
        DB::table('dompet_mitra')->updateOrInsert(
            ['tenant_id' => $pemilik->tenant_id],
            ['saldo' => $saldo, 'created_at' => now(), 'updated_at' => now()]
        );
    }

    private function catatTransaksi(User $pemilik, string $tipe, int $jumlah, int $saldoSetelah, ?int $pesananMitraId, string $keterangan): void
    {
        DB::table('transaksi_dompet')->insert([
            'tenant_id' => $pemilik->tenant_id,
            'tipe' => $tipe,
            'jumlah' => $jumlah,
            'saldo_setelah' => $saldoSetelah,
            'keterangan' => $keterangan,
            'pesanan_mitra_id' => $pesananMitraId,
            'pencairan_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function saldo(User $pemilik): int
    {
        return (int) DB::table('dompet_mitra')->where('tenant_id', $pemilik->tenant_id)->value('saldo');
    }

    // ---------- akses ----------

    public function test_dashboard_ditolak_untuk_tamu_non_mitra_dan_mitra_nonaktif(): void
    {
        $this->get(route('mitra.dashboard'))->assertRedirect(route('mitra.login'));

        Livewire::actingAs(User::factory()->create())->test('mitra::dashboard')->assertForbidden();
        Livewire::actingAs($this->mitra('nonaktif'))->test('mitra::dashboard')->assertForbidden();
    }

    public function test_aksi_ditolak_bila_mitra_dinonaktifkan_saat_halaman_masih_terbuka(): void
    {
        $user = $this->mitra();
        $pesanan = $this->pesananMasuk($user);

        $halaman = Livewire::actingAs($user)->test('mitra::dashboard');

        // admin menonaktifkan mitra ketika halaman masih terbuka di browser mitra
        Mitra::query()->whereKey($user->tenant_id)->update(['status' => 'nonaktif']);
        $user->unsetRelation('mitra');

        $halaman->call('centang', $pesanan->id)->assertForbidden();

        $this->assertSame('menunggu', $pesanan->fresh()->status);
        $this->assertSame(0, DB::table('transaksi_dompet')->count());
    }

    // ---------- isolasi antar mitra ----------

    public function test_mitra_tidak_bisa_mencentang_atau_membatalkan_pesanan_mitra_lain(): void
    {
        $user = $this->mitra();
        $lain = $this->mitra();
        $menungguLain = $this->pesananMasuk($lain);
        $selesaiLain = $this->pesananMasuk($lain, 90000, 'selesai');

        Livewire::actingAs($user)->test('mitra::dashboard')
            ->call('centang', $menungguLain->id)->assertNotFound();
        Livewire::actingAs($user)->test('mitra::dashboard')
            ->call('batalkanCentang', $selesaiLain->id)->assertNotFound();

        $this->assertSame('menunggu', $menungguLain->fresh()->status);
        $this->assertSame('selesai', $selesaiLain->fresh()->status);
        $this->assertSame(0, DB::table('transaksi_dompet')->count());
        $this->assertSame(0, DB::table('dompet_mitra')->count());
    }

    public function test_mitra_tidak_melihat_pesanan_atau_dompet_mitra_lain(): void
    {
        $user = $this->mitra();
        $lain = $this->mitra();
        $milikku = $this->pesananMasuk($user);
        $milikLain = $this->pesananMasuk($lain);

        $this->setSaldo($lain, 7777777);
        $this->catatTransaksi($lain, 'kredit', 7777777, 7777777, $milikLain->id, 'Rahasia dompet lain');

        Livewire::actingAs($user)->test('mitra::dashboard')
            ->assertSee($milikku->pesanan->nomor_pesanan)
            ->assertDontSee($milikLain->pesanan->nomor_pesanan)
            ->assertDontSee('Rahasia dompet lain')
            ->assertDontSee('7.777.777');
    }

    public function test_pencarian_kode_mencakup_semua_status_tapi_tidak_menembus_mitra_lain(): void
    {
        $user = $this->mitra();
        $lain = $this->mitra();
        $milikku = $this->pesananMasuk($user, 90000, 'selesai');
        $milikLain = $this->pesananMasuk($lain);

        $halaman = Livewire::actingAs($user)->test('mitra::dashboard')
            ->set('filterStatus', 'menunggu')        // filter menyembunyikan pesanan selesai
            ->set('cari', $milikku->pesanan->nomor_pesanan)
            ->assertSee($milikku->pesanan->nomor_pesanan);   // tapi pencarian menembus filter status

        $halaman->set('cari', $milikLain->pesanan->nomor_pesanan)
            ->assertSee('Kode pesanan tidak ditemukan');
    }

    // ---------- alur loket & dompet ----------

    public function test_centang_batalkan_dan_centang_ulang_menggerakkan_saldo_dengan_benar(): void
    {
        $user = $this->mitra();
        $pm = $this->pesananMasuk($user, 90000);

        $halaman = Livewire::actingAs($user)->test('mitra::dashboard');

        $halaman->call('centang', $pm->id)->assertSee('dicentang');
        $this->assertSame('selesai', $pm->fresh()->status);
        $this->assertSame(90000, $this->saldo($user));

        $halaman->call('batalkanCentang', $pm->id);
        $this->assertSame('menunggu', $pm->fresh()->status);
        $this->assertSame(0, $this->saldo($user));

        // centang ulang HARUS mengkredit lagi (kode lama gagal di sini)
        $halaman->call('centang', $pm->id);
        $this->assertSame('selesai', $pm->fresh()->status);
        $this->assertSame(90000, $this->saldo($user));

        $this->assertSame(2, DB::table('transaksi_dompet')->where('tipe', 'kredit')->count());
        $this->assertSame(1, DB::table('transaksi_dompet')->where('tipe', 'debit')->count());
    }

    public function test_centang_dua_kali_ditolak_dan_saldo_tidak_bertambah_dua_kali(): void
    {
        $user = $this->mitra();
        $pm = $this->pesananMasuk($user, 90000);

        $halaman = Livewire::actingAs($user)->test('mitra::dashboard');
        $halaman->call('centang', $pm->id);

        // rombongan kedua memakai kode yang sama
        $halaman->call('centang', $pm->id)->assertSee('sudah berstatus selesai');

        $this->assertSame(90000, $this->saldo($user));
        $this->assertSame(1, DB::table('transaksi_dompet')->where('tipe', 'kredit')->count());
    }

    public function test_batalkan_centang_ditolak_bila_saldo_lebih_kecil_dari_yang_dikreditkan(): void
    {
        $user = $this->mitra();
        $pm = $this->pesananMasuk($user, 90000, 'selesai');

        // sudah dikreditkan 90.000, tetapi saldo sekarang tinggal 50.000 (mis. sebagian dicairkan)
        $this->setSaldo($user, 50000);
        $this->catatTransaksi($user, 'kredit', 90000, 140000, $pm->id, 'Kredit awal');

        Livewire::actingAs($user)->test('mitra::dashboard')
            ->call('batalkanCentang', $pm->id)
            ->assertSee('tidak bisa dibatalkan');

        $this->assertSame('selesai', $pm->fresh()->status);
        $this->assertSame(50000, $this->saldo($user));
        $this->assertSame(0, DB::table('transaksi_dompet')->where('tipe', 'debit')->count());
    }
}