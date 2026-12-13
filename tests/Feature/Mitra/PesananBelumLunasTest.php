<?php

namespace Tests\Feature\Mitra;

use App\Models\Mitra;
use App\Models\Pesanan;
use App\Models\PesananMitra;
use App\Models\User;
use App\Support\Tenancy\MitraContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pesanan yang belum lunas tidak boleh terlihat oleh mitra (dashboard / centang loket).
 */
class PesananBelumLunasTest extends TestCase
{
    use RefreshDatabase;

    public function test_mitra_baru_melihat_pesanan_setelah_pesanan_lunas(): void
    {
        $mitra = Mitra::unguarded(fn () => Mitra::create([
            'nama' => 'Mitra Uji', 'slug' => 'mitra-uji', 'email' => 'uji@mitra.test', 'status' => 'aktif',
        ]));

        $pesanan = Pesanan::unguarded(fn () => Pesanan::create([
            'nomor_pesanan' => 'BEX-TEST-LUNAS',
            'pengguna_id' => User::factory()->create()->id,
            'status' => Pesanan::STATUS_MENUNGGU_PEMBAYARAN,
            'subtotal' => 100000,
            'biaya_layanan' => 0,
            'total_bayar' => 100000,
        ]));

        PesananMitra::unguarded(fn () => PesananMitra::create([
            'pesanan_id' => $pesanan->id,
            'tenant_id' => $mitra->id,
            'status' => PesananMitra::STATUS_MENUNGGU,
            'subtotal' => 100000,
            'persentase_komisi_snapshot' => 10,
            'nominal_komisi' => 10000,
            'nominal_diterima_mitra' => 90000,
        ]));

        // Tanpa context mitra (wisatawan / admin / sistem): tetap terlihat.
        $this->assertSame(1, PesananMitra::count());

        app(MitraContext::class)->set($mitra);

        $this->assertSame(0, PesananMitra::count());

        foreach ([Pesanan::STATUS_DIBATALKAN, Pesanan::STATUS_KEDALUWARSA] as $status) {
            $pesanan->update(['status' => $status]);
            $this->assertSame(0, PesananMitra::count(), "status {$status} seharusnya tidak terlihat");
        }

        $pesanan->update(['status' => Pesanan::STATUS_DIBAYAR]);
        $this->assertSame(1, PesananMitra::count());
    }
}