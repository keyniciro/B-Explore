<?php

namespace Tests\Feature\Pembayaran;

use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\User;
use App\Support\Pembayaran\MidtransGateway;
use App\Support\Pembayaran\PembayaranService;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class SiapkanSnapTest extends TestCase
{
    use RefreshDatabase;

    private function pesananMenunggu(): Pesanan
    {
        $pesanan = Pesanan::unguarded(fn () => Pesanan::create([
            'nomor_pesanan' => 'BEX-TEST-SNAP',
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

    public function test_snap_token_disimpan_dan_dipakai_ulang_tanpa_menghubungi_midtrans_lagi(): void
    {
        $this->mock(MidtransGateway::class, function (MockInterface $mock): void {
            $mock->shouldReceive('buatTransaksiSnap')->once()->andReturn([
                'token' => 'token-uji-123',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/token-uji-123',
            ]);
        });

        $pesanan = $this->pesananMenunggu();
        $service = app(PembayaranService::class);

        $pertama = $service->siapkanSnap($pesanan);
        $kedua = $service->siapkanSnap($pesanan->fresh());

        $this->assertSame('token-uji-123', $pertama->snap_token);
        $this->assertSame('token-uji-123', $kedua->snap_token);
        $this->assertDatabaseHas('pembayaran', ['pesanan_id' => $pesanan->id, 'snap_token' => 'token-uji-123']);
    }

    public function test_pesanan_yang_sudah_tidak_menunggu_ditolak(): void
    {
        $this->mock(MidtransGateway::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('buatTransaksiSnap');
        });

        $pesanan = $this->pesananMenunggu();
        $pesanan->update(['status' => Pesanan::STATUS_DIBAYAR]);

        $this->expectException(DomainException::class);

        app(PembayaranService::class)->siapkanSnap($pesanan->fresh());
    }

    public function test_pesanan_yang_lewat_batas_waktu_ditolak(): void
    {
        $this->mock(MidtransGateway::class, function (MockInterface $mock): void {
            $mock->shouldNotReceive('buatTransaksiSnap');
        });

        $pesanan = $this->pesananMenunggu();
        Pembayaran::where('pesanan_id', $pesanan->id)->update(['kedaluwarsa_pada' => now()->subMinute()]);

        $this->expectException(DomainException::class);

        app(PembayaranService::class)->siapkanSnap($pesanan->fresh());
    }
}