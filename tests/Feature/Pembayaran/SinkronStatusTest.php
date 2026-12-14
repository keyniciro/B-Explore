<?php

namespace Tests\Feature\Pembayaran;

use App\Models\ItemPesanan;
use App\Models\JadwalPaket;
use App\Models\Mitra;
use App\Models\PaketWisata;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\PesananMitra;
use App\Models\User;
use App\Support\Pembayaran\MidtransGateway;
use App\Support\Pembayaran\PembayaranService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class SinkronStatusTest extends TestCase
{
    use RefreshDatabase;

    private function pesananMenunggu(): Pesanan
    {
        $pesanan = Pesanan::unguarded(fn () => Pesanan::create([
            'nomor_pesanan' => 'BEX-TEST-SINKRON',
            'pengguna_id' => User::factory()->create()->id,
            'status' => Pesanan::STATUS_MENUNGGU_PEMBAYARAN,
            'subtotal' => 150000,
            'biaya_layanan' => 0,
            'total_bayar' => 150000,
        ]));

        Pembayaran::unguarded(fn () => Pembayaran::create([
            'pesanan_id' => $pesanan->id,
            'metode' => 'midtrans',
            'referensi' => $pesanan->nomor_pesanan,
            'jumlah_bayar' => 150000,
            'status' => Pembayaran::STATUS_MENUNGGU,
            'kedaluwarsa_pada' => now()->addHour(),
        ]));

        return $pesanan;
    }

    /** Midtrans (Get Status API) menjawab $payload sebanyak $kali; null = transaksi belum ada. */
    private function midtransMenjawab(?array $payload, int $kali = 1): void
    {
        $this->mock(MidtransGateway::class, function (MockInterface $mock) use ($payload, $kali): void {
            $mock->shouldReceive('statusTransaksi')->times($kali)->andReturn($payload);
        });
    }

    private function payload(array $ubah = []): array
    {
        return array_merge([
            'order_id' => 'BEX-TEST-SINKRON',
            'status_code' => '200',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'payment_type' => 'bank_transfer',
            'gross_amount' => '150000.00',
        ], $ubah);
    }

    public function test_settlement_melunasi_pesanan_dan_tidak_menghubungi_midtrans_lagi(): void
    {
        $this->midtransMenjawab($this->payload());
        $pesanan = $this->pesananMenunggu();
        $service = app(PembayaranService::class);

        $hasil = $service->sinkronDariMidtrans($pesanan);

        $this->assertSame(Pesanan::STATUS_DIBAYAR, $hasil->status);
        $this->assertNotNull($hasil->dibayar_pada);
        $this->assertDatabaseHas('pembayaran', [
            'pesanan_id' => $pesanan->id,
            'status' => Pembayaran::STATUS_BERHASIL,
            'metode' => 'bank_transfer',
        ]);

        // Pesanan sudah final: pemanggilan kedua tidak boleh menghubungi Midtrans (mock hanya 1x).
        $ulang = $service->sinkronDariMidtrans($hasil);
        $this->assertSame(Pesanan::STATUS_DIBAYAR, $ulang->status);
    }

    public function test_capture_dengan_fraud_challenge_belum_dianggap_lunas(): void
    {
        $this->midtransMenjawab($this->payload(['transaction_status' => 'capture', 'fraud_status' => 'challenge']));
        $pesanan = $this->pesananMenunggu();

        $hasil = app(PembayaranService::class)->sinkronDariMidtrans($pesanan);

        $this->assertSame(Pesanan::STATUS_MENUNGGU_PEMBAYARAN, $hasil->status);
    }

    public function test_jumlah_yang_tidak_cocok_tidak_melunasi_pesanan(): void
    {
        $this->midtransMenjawab($this->payload(['gross_amount' => '1000.00']));
        $pesanan = $this->pesananMenunggu();

        $hasil = app(PembayaranService::class)->sinkronDariMidtrans($pesanan);

        $this->assertSame(Pesanan::STATUS_MENUNGGU_PEMBAYARAN, $hasil->status);
    }

    public function test_transaksi_yang_belum_ada_di_midtrans_membuat_pesanan_tetap_menunggu(): void
    {
        $this->midtransMenjawab(null);
        $pesanan = $this->pesananMenunggu();

        $hasil = app(PembayaranService::class)->sinkronDariMidtrans($pesanan);

        $this->assertSame(Pesanan::STATUS_MENUNGGU_PEMBAYARAN, $hasil->status);
    }

    public function test_expire_menutup_pesanan_dan_mengembalikan_kuota_paket(): void
    {
        $this->midtransMenjawab($this->payload(['transaction_status' => 'expire', 'status_code' => '407']));
        $pesanan = $this->pesananMenunggu();

        $mitra = Mitra::unguarded(fn () => Mitra::create([
            'nama' => 'Mitra Sinkron',
            'slug' => 'mitra-sinkron',
            'email' => 'sinkron@mitra.test',
            'status' => 'aktif',
        ]));

        $paket = PaketWisata::create([
            'tenant_id' => $mitra->id,
            'nama' => 'Paket Uji',
            'slug' => 'paket-uji',
            'harga' => 75000,
        ]);

        $jadwal = JadwalPaket::unguarded(fn () => JadwalPaket::create([
            'paket_id' => $paket->id,
            'tanggal_berangkat' => '2027-01-10',
            'kuota' => 5,
            'kuota_terisi' => 5,
            'status' => JadwalPaket::STATUS_PENUH,
        ]));

        $bagian = PesananMitra::unguarded(fn () => PesananMitra::create([
            'pesanan_id' => $pesanan->id,
            'tenant_id' => $mitra->id,
            'status' => PesananMitra::STATUS_MENUNGGU,
            'subtotal' => 150000,
            'persentase_komisi_snapshot' => 10,
            'nominal_komisi' => 15000,
            'nominal_diterima_mitra' => 135000,
        ]));

        ItemPesanan::unguarded(fn () => ItemPesanan::create([
            'pesanan_mitra_id' => $bagian->id,
            'jenis_produk' => 'paket',
            'paket_id' => $paket->id,
            'jadwal_paket_id' => $jadwal->id,
            'nama_produk_snapshot' => 'Paket Uji',
            'harga_satuan_snapshot' => 75000,
            'jumlah' => 2,
            'subtotal' => 150000,
            'tanggal_kunjungan' => '2027-01-10',
        ]));

        $hasil = app(PembayaranService::class)->sinkronDariMidtrans($pesanan);

        $this->assertSame(Pesanan::STATUS_KEDALUWARSA, $hasil->status);
        $this->assertDatabaseHas('pembayaran', ['pesanan_id' => $pesanan->id, 'status' => Pembayaran::STATUS_KEDALUWARSA]);

        $jadwal->refresh();
        $this->assertSame(3, $jadwal->kuota_terisi);
        $this->assertSame(JadwalPaket::STATUS_DIBUKA, $jadwal->status);
    }

    public function test_webhook_menerapkan_status_dari_midtrans_walau_tanda_tangan_salah(): void
    {
        $this->midtransMenjawab($this->payload());
        $pesanan = $this->pesananMenunggu();

        $this->postJson('/api/pembayaran/midtrans/notifikasi', $this->payload(['signature_key' => 'salah']))
            ->assertOk()
            ->assertJson(['ok' => true, 'status' => Pesanan::STATUS_DIBAYAR]);

        $this->assertSame(Pesanan::STATUS_DIBAYAR, $pesanan->fresh()->status);
    }

    public function test_webhook_untuk_order_tidak_dikenal_dibalas_200_tanpa_menghubungi_midtrans(): void
    {
        $this->mock(MidtransGateway::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('statusTransaksi');
        });

        $this->postJson('/api/pembayaran/midtrans/notifikasi', ['order_id' => 'TIDAK-ADA'])
            ->assertOk()
            ->assertJson(['ok' => true]);
    }

    public function test_tanda_tangan_notifikasi_diverifikasi_dengan_signature_secret_key(): void
    {
        config(['services.midtrans.signature_secret_key' => 'rahasia-uji']);

        $payload = ['order_id' => 'BEX-1', 'status_code' => '200', 'gross_amount' => '150000.00'];
        $payload['signature_key'] = hash('sha512', 'BEX-1'.'200'.'150000.00'.'rahasia-uji');

        $service = app(PembayaranService::class);

        $this->assertTrue($service->tandaTanganValid($payload));
        $this->assertFalse($service->tandaTanganValid([...$payload, 'signature_key' => 'palsu']));
    }
}