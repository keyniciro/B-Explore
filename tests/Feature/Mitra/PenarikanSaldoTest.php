<?php

namespace Tests\Feature\Mitra;

use App\Models\DompetMitra;
use App\Models\JadwalPaket;
use App\Models\Mitra;
use App\Models\PaketWisata;
use App\Models\PencairanDana;
use App\Models\Pesanan;
use App\Models\TransaksiDompet;
use App\Models\User;
use App\Modules\Wisatawan\Services\CheckoutService;
use App\Modules\Wisatawan\Services\TouristCartService;
use App\Support\Keuangan\DompetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Saldo dompet mitra, pengajuan penarikan oleh mitra, dan persetujuan oleh admin.
 * Jalankan: php artisan test --filter=PenarikanSaldoTest
 */
class PenarikanSaldoTest extends TestCase
{
    use RefreshDatabase;

    private int $urut = 0;

    private function mitra(string $status = 'aktif', int $komisi = 10): User
    {
        $n = ++$this->urut;

        $mitra = Mitra::unguarded(fn () => Mitra::create([
            'nama' => "Mitra {$n}", 'slug' => "mitra-{$n}", 'email' => "m{$n}@mitra.test",
            'status' => $status, 'persentase_komisi' => $komisi,
        ]));

        $user = User::factory()->create();
        $user->forceFill(['role' => User::ROLE_MITRA, 'tenant_id' => $mitra->id])->save();

        return $user;
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => User::ROLE_ADMIN])->save();

        return $admin;
    }

    private function isiSaldo(User $mitra, int $saldo): void
    {
        DompetMitra::query()->create(['tenant_id' => $mitra->tenant_id, 'saldo' => $saldo]);
    }

    private function saldo(User $mitra): int
    {
        return app(DompetService::class)->saldo((int) $mitra->tenant_id);
    }

    private function ajukanLangsung(User $mitra, int $jumlah = 100000, string $rekening = 'BCA · 1234567890 · a.n. Sari'): PencairanDana
    {
        return app(DompetService::class)->ajukanPencairan((int) $mitra->tenant_id, $jumlah, $rekening);
    }

    /** Wisatawan memesan paket milik $pemilik, checkout, lalu pesanan dilunasi lewat jalur yang sama dengan Midtrans. */
    private function pesanDanBayar(User $pemilik, int $peserta, int $harga = 100000): Pesanan
    {
        $paket = new PaketWisata;
        $paket->forceFill([
            'tenant_id' => $pemilik->tenant_id, 'nama' => 'Paket Uji', 'slug' => 'paket-uji-'.++$this->urut,
            'harga' => $harga, 'durasi_hari' => 1, 'durasi_malam' => 0, 'min_peserta' => 1, 'status' => 'aktif',
        ])->save();

        $jadwal = new JadwalPaket;
        $jadwal->forceFill([
            'paket_id' => $paket->id, 'tanggal_berangkat' => now()->addDays(5)->toDateString(),
            'kuota' => 20, 'kuota_terisi' => 0, 'status' => 'dibuka',
        ])->save();

        $wisatawan = User::factory()->create();
        app(TouristCartService::class)->add($wisatawan, 'package', $paket->id, $peserta, $jadwal->tanggal_berangkat->toDateString());

        $pesanan = app(CheckoutService::class)->checkout($wisatawan);

        // Meniru Midtrans melaporkan settlement: pesanan jadi lunas dan dompet mitra dikreditkan.
        return app(\App\Support\Pembayaran\PembayaranService::class)->terapkanStatus($pesanan, [
            'transaction_status' => 'settlement',
            'status_code' => '200',
            'gross_amount' => (string) $pesanan->total_bayar,
            'payment_type' => 'bank_transfer',
        ]);
    }

    // ---------- saldo masuk dari penjualan ----------

    public function test_checkout_mengkreditkan_hasil_penjualan_setelah_komisi_ke_dompet_mitra(): void
    {
        $mitra = $this->mitra(komisi: 10);

        // 2 peserta x Rp 100.000 = 200.000; komisi 10% = 20.000; mitra menerima 180.000
        $pesanan = $this->pesanDanBayar($mitra, 2);

        $this->assertSame(180000, $this->saldo($mitra));

        $transaksi = TransaksiDompet::query()->where('tenant_id', $mitra->tenant_id)->sole();
        $this->assertSame('kredit', $transaksi->tipe);
        $this->assertSame(180000, $transaksi->jumlah);
        $this->assertSame(180000, $transaksi->saldo_setelah);
        $this->assertStringContainsString($pesanan->nomor_pesanan, (string) $transaksi->keterangan);
    }

    public function test_kredit_dari_pesanan_yang_sama_tidak_pernah_ganda(): void
    {
        $mitra = $this->mitra();
        $pesanan = $this->pesanDanBayar($mitra, 1);
        $pesananMitra = $pesanan->mitraPesanan()->firstOrFail();

        $this->assertFalse(app(DompetService::class)->kreditDariPesanan($pesananMitra));
        $this->assertSame(90000, $this->saldo($mitra));
        $this->assertSame(1, TransaksiDompet::query()->count());
    }

    public function test_perintah_sinkron_mengkreditkan_pesanan_lama_sekali_saja(): void
    {
        $mitra = $this->mitra();
        $this->pesanDanBayar($mitra, 1);

        // meniru data lama: pesanan sudah dibayar sebelum fitur dompet ada
        TransaksiDompet::query()->delete();
        DompetMitra::query()->update(['saldo' => 0]);

        $this->artisan('dompet:sinkron')->assertExitCode(0);
        $this->artisan('dompet:sinkron')->assertExitCode(0);

        $this->assertSame(90000, $this->saldo($mitra));
        $this->assertSame(1, TransaksiDompet::query()->count());
    }

    // ---------- mitra mengajukan penarikan ----------

    public function test_hanya_mitra_aktif_boleh_membuka_halaman_saldo(): void
    {
        $this->get(route('mitra.kelola.dompet'))->assertRedirect(route('mitra.login'));
        $this->actingAs(User::factory()->create())->get(route('mitra.kelola.dompet'))->assertForbidden();
        $this->actingAs($this->mitra('nonaktif'))->get(route('mitra.kelola.dompet'))->assertForbidden();

        $mitra = $this->mitra();
        $this->isiSaldo($mitra, 250000);
        $this->actingAs($mitra)->get(route('mitra.kelola.dompet'))->assertOk()->assertSee('250.000');
    }

    public function test_mitra_mengajukan_penarikan_dan_dana_langsung_ditahan(): void
    {
        $mitra = $this->mitra();
        $this->isiSaldo($mitra, 500000);

        Livewire::actingAs($mitra)->test('mitra::dompet')
            ->set('jumlah', 100000)->set('bank', 'BCA')
            ->set('no_rekening', '123 4567-890')->set('atas_nama', 'Sari Mitra')
            ->call('ajukan')->assertHasNoErrors();

        $pencairan = PencairanDana::query()->sole();
        $this->assertSame((int) $mitra->tenant_id, (int) $pencairan->tenant_id);
        $this->assertSame('diajukan', $pencairan->status);
        $this->assertSame(100000, $pencairan->jumlah);
        $this->assertStringContainsString('1234567890', $pencairan->rekening_tujuan);

        $this->assertSame(400000, $this->saldo($mitra));
        $debit = TransaksiDompet::query()->where('tipe', 'debit')->sole();
        $this->assertSame($pencairan->id, (int) $debit->pencairan_id);
        $this->assertSame(400000, $debit->saldo_setelah);
    }

    public function test_penarikan_ditolak_bila_di_bawah_minimum_atau_melebihi_saldo(): void
    {
        $mitra = $this->mitra();
        $this->isiSaldo($mitra, 500000);

        $isi = fn ($komponen, int $jumlah) => $komponen
            ->set('jumlah', $jumlah)->set('bank', 'BCA')->set('no_rekening', '1234567890')->set('atas_nama', 'Sari');

        $komponen = Livewire::actingAs($mitra)->test('mitra::dompet');

        $isi($komponen, 10000)->call('ajukan')->assertHasErrors(['jumlah']);
        $isi($komponen, 600000)->call('ajukan')->assertHasErrors(['jumlah']);

        $this->assertSame(0, PencairanDana::query()->count());
        $this->assertSame(500000, $this->saldo($mitra));
    }

    public function test_nomor_rekening_harus_angka(): void
    {
        $mitra = $this->mitra();
        $this->isiSaldo($mitra, 500000);

        Livewire::actingAs($mitra)->test('mitra::dompet')
            ->set('jumlah', 100000)->set('bank', 'BCA')->set('no_rekening', 'abc123')->set('atas_nama', 'Sari')
            ->call('ajukan')->assertHasErrors(['no_rekening']);
    }

    public function test_tidak_bisa_mengajukan_lagi_selama_ada_pengajuan_menunggu(): void
    {
        $mitra = $this->mitra();
        $this->isiSaldo($mitra, 500000);
        $this->ajukanLangsung($mitra);

        Livewire::actingAs($mitra)->test('mitra::dompet')
            ->assertSee('masih punya pengajuan')
            ->set('jumlah', 100000)->set('bank', 'BCA')->set('no_rekening', '1234567890')->set('atas_nama', 'Sari')
            ->call('ajukan')->assertHasErrors(['jumlah']);

        $this->assertSame(1, PencairanDana::query()->count());
        $this->assertSame(400000, $this->saldo($mitra));
    }

    public function test_mitra_hanya_melihat_penarikan_miliknya(): void
    {
        $saya = $this->mitra();
        $lain = $this->mitra();
        $this->isiSaldo($saya, 500000);
        $this->isiSaldo($lain, 500000);
        $this->ajukanLangsung($lain, 100000, 'BANKLAIN · 9999999999 · a.n. Orang Lain');

        Livewire::actingAs($saya)->test('mitra::dompet')
            ->assertDontSee('BANKLAIN')
            ->assertSee('Belum ada penarikan');
    }

    // ---------- admin memutuskan ----------

    public function test_hanya_admin_boleh_membuka_halaman_pencairan(): void
    {
        $this->get(route('admin.pencairan-dana'))->assertRedirect(route('login'));
        $this->actingAs($this->mitra())->get(route('admin.pencairan-dana'))->assertForbidden();

        Livewire::actingAs($this->mitra())->test('admin::pencairan-dana')->assertForbidden();
        Livewire::actingAs(User::factory()->create())->test('admin::pencairan-dana')->assertForbidden();

        $this->actingAs($this->admin())->get(route('admin.pencairan-dana'))->assertOk();
    }

    public function test_admin_menyetujui_penarikan_saldo_tidak_berubah_lagi(): void
    {
        $mitra = $this->mitra();
        $this->isiSaldo($mitra, 500000);
        $pencairan = $this->ajukanLangsung($mitra);
        $admin = $this->admin();

        Livewire::actingAs($admin)->test('admin::pencairan-dana')
            ->assertSee('Rp 100.000')
            ->call('setujui', $pencairan->id)
            ->assertSee('Penarikan disetujui');

        $pencairan->refresh();
        $this->assertSame('selesai', $pencairan->status);
        $this->assertSame($admin->id, (int) $pencairan->diproses_oleh);
        $this->assertNotNull($pencairan->diproses_pada);

        $this->assertSame(400000, $this->saldo($mitra));
        $this->assertSame(1, TransaksiDompet::query()->where('tenant_id', $mitra->tenant_id)->where('tipe', 'debit')->count());
        $this->assertSame(0, TransaksiDompet::query()->where('tenant_id', $mitra->tenant_id)->where('keterangan', 'like', 'Pengembalian%')->count());
    }

    public function test_admin_menolak_wajib_alasan_dan_dana_dikembalikan(): void
    {
        $mitra = $this->mitra();
        $this->isiSaldo($mitra, 500000);
        $pencairan = $this->ajukanLangsung($mitra);

        $komponen = Livewire::actingAs($this->admin())->test('admin::pencairan-dana')
            ->call('mulaiTolak', $pencairan->id);

        $komponen->set('alasan', 'pendek')->call('tolak')->assertHasErrors(['alasan']);
        $this->assertSame('diajukan', $pencairan->fresh()->status);
        $this->assertSame(400000, $this->saldo($mitra));

        $komponen->set('alasan', 'Nama pemilik rekening tidak sesuai.')->call('tolak')->assertHasNoErrors();

        $pencairan->refresh();
        $this->assertSame('ditolak', $pencairan->status);
        $this->assertSame('Nama pemilik rekening tidak sesuai.', $pencairan->catatan_admin);

        // dana yang ditahan kembali ke saldo + tercatat sebagai kredit
        $this->assertSame(500000, $this->saldo($mitra));
        $kredit = TransaksiDompet::query()->where('tipe', 'kredit')->where('pencairan_id', $pencairan->id)->sole();
        $this->assertSame(100000, $kredit->jumlah);
        $this->assertSame(500000, $kredit->saldo_setelah);

        // mitra bisa mengajukan lagi dan melihat alasan penolakan
        Livewire::actingAs($mitra)->test('mitra::dompet')->assertSee('Nama pemilik rekening tidak sesuai.');
    }

    public function test_pengajuan_yang_sudah_diputuskan_tidak_bisa_diputuskan_lagi(): void
    {
        $mitra = $this->mitra();
        $this->isiSaldo($mitra, 500000);
        $pencairan = $this->ajukanLangsung($mitra);
        $admin = $this->admin();
        $service = app(DompetService::class);

        $this->assertTrue($service->setujuiPencairan($pencairan->id, $admin));
        $this->assertFalse($service->setujuiPencairan($pencairan->id, $admin));
        $this->assertFalse($service->tolakPencairan($pencairan->id, 'Terlambat menolak.', $admin));

        // tidak ada pengembalian dana ganda
        $this->assertSame('selesai', $pencairan->fresh()->status);
        $this->assertSame(400000, $this->saldo($mitra));
    }

    public function test_service_keputusan_menolak_pengguna_bukan_admin(): void
    {
        $mitra = $this->mitra();
        $this->isiSaldo($mitra, 500000);
        $pencairan = $this->ajukanLangsung($mitra);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);

        app(DompetService::class)->setujuiPencairan($pencairan->id, $mitra);
    }
}
