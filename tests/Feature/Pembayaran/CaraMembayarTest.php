<?php

namespace Tests\Feature\Pembayaran;

use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\User;
use App\Support\Pembayaran\MidtransGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mockery\MockInterface;
use Tests\TestCase;

class CaraMembayarTest extends TestCase
{
    use RefreshDatabase;

    private function pesananMenunggu(User $pembeli): Pesanan
    {
        $pesanan = Pesanan::unguarded(fn () => Pesanan::create([
            'nomor_pesanan' => 'BEX-TEST-CARA',
            'pengguna_id' => $pembeli->id,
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

    private function midtransMenyiapkanToken(): void
    {
        $this->partialMock(MidtransGateway::class, function (MockInterface $mock): void {
            $mock->shouldReceive('buatTransaksiSnap')->andReturn([
                'token' => 'token-cara-1',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/token-cara-1',
            ]);
        });
    }

    public function test_panel_cara_membayar_tampil_di_mode_sandbox(): void
    {
        $this->midtransMenyiapkanToken();
        config(['services.midtrans.is_production' => false]);

        $pembeli = User::factory()->create();
        $pesanan = $this->pesananMenunggu($pembeli);

        Livewire::actingAs($pembeli)
            ->test('wisatawan::bayar', ['nomor' => $pesanan->nomor_pesanan])
            ->assertSee('Cara membayar (mode uji)')
            ->assertSee('simulator.sandbox.midtrans.com/v2/qris/index', false)
            ->assertSee('4811 1111 1111 1114');
    }

    public function test_panel_cara_membayar_tidak_tampil_di_mode_production(): void
    {
        $this->midtransMenyiapkanToken();
        config(['services.midtrans.is_production' => true]);

        $pembeli = User::factory()->create();
        $pesanan = $this->pesananMenunggu($pembeli);

        Livewire::actingAs($pembeli)
            ->test('wisatawan::bayar', ['nomor' => $pesanan->nomor_pesanan])
            ->assertDontSee('Cara membayar (mode uji)')
            ->assertDontSee('4811 1111 1111 1114');
    }
}