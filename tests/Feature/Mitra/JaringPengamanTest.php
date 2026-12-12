<?php

namespace Tests\Feature\Mitra;

use App\Models\JenisTiket;
use App\Models\Mitra;
use App\Models\PaketWisata;
use App\Models\PesananMitra;
use App\Models\User;
use App\Support\Tenancy\MitraContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class JaringPengamanTest extends TestCase
{
    use RefreshDatabase;

    private function mitra(string $n): User
    {
        $mitra = Mitra::unguarded(fn () => Mitra::create([
            'nama' => "Mitra {$n}", 'slug' => "mitra-{$n}", 'email' => "{$n}@mitra.test", 'status' => 'aktif',
        ]));

        $user = User::factory()->create();
        $user->forceFill(['role' => User::ROLE_MITRA, 'tenant_id' => $mitra->id])->save();

        return $user;
    }

    private function paket(User $pemilik): PaketWisata
    {
        return PaketWisata::create([
            'tenant_id' => $pemilik->tenant_id, 'nama' => 'Paket', 'slug' => 'paket', 'harga' => 1000,
        ]);
    }

    public function test_query_tanpa_where_tetap_terbatas_ke_mitra_aktif(): void
    {
        $a = $this->mitra('a');
        $b = $this->mitra('b');
        $this->paket($a);
        $milikB = $this->paket($b);

        app(MitraContext::class)->set($a->mitra);

        $this->assertSame(1, PaketWisata::count());
        $this->assertNull(PaketWisata::find($milikB->id));
        $this->assertSame(0, PaketWisata::whereKey($milikB->id)->delete());

        // tanpa context (wisatawan/admin) semua produk tetap terbaca
        app(MitraContext::class)->clear();
        $this->assertSame(2, PaketWisata::count());
    }

    public function test_semua_model_milik_mitra_memakai_filter(): void
    {
        foreach ([new PaketWisata, new JenisTiket, new PesananMitra] as $model) {
            $this->assertTrue($model::hasGlobalScope('mitra'), $model::class);
        }
    }

    public function test_context_dibersihkan_setelah_request_termasuk_saat_404(): void
    {
        $a = $this->mitra('a');
        $milikB = $this->paket($this->mitra('b'));

        $halaman = Livewire::actingAs($a)->test('mitra::paket');
        $this->assertFalse(app(MitraContext::class)->has());

        $halaman->call('hapus', $milikB->id)->assertNotFound();
        $this->assertFalse(app(MitraContext::class)->has());
    }
}