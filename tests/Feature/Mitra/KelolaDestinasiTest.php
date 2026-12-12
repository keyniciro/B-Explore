<?php

namespace Tests\Feature\Mitra;

use App\Models\Destinasi;
use App\Models\Mitra;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class KelolaDestinasiTest extends TestCase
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

    private function png(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('a.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGP4z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg=='));
    }

    public function test_mitra_mengubah_destinasi_dan_foto_sendiri_saja(): void
    {
        Storage::fake('public');
        $a = $this->mitra('a');
        $b = $this->mitra('b');
        $milikA = Destinasi::create(['tenant_id' => $a->tenant_id, 'nama' => 'A', 'slug' => 'a']);
        $milikB = Destinasi::create(['tenant_id' => $b->tenant_id, 'nama' => 'B', 'slug' => 'b']);

        $this->actingAs($a)->get(route('mitra.destinasi'))->assertOk();

        Livewire::actingAs($a)->test('mitra::destinasi')
            ->call('edit', $milikA->id)->set('deskripsi', 'Baru')->set('foto', $this->png())
            ->call('simpan')->assertHasNoErrors();

        $this->assertSame('Baru', $milikA->fresh()->deskripsi);
        $this->assertSame(1, $milikA->gambar()->count());

        Livewire::actingAs($a)->test('mitra::destinasi')->call('edit', $milikB->id)->assertNotFound();
    }

    public function test_foto_profil_hanya_untuk_mitra(): void
    {
        Storage::fake('public');
        $a = $this->mitra('a');

        Livewire::actingAs($a)->test('mitra::foto-profil')->set('foto', $this->png())->call('simpan')->assertHasNoErrors();
        $this->assertNotNull($a->mitra->fresh()->logo);

        Livewire::actingAs(User::factory()->create())->test('mitra::foto-profil')->call('simpan')->assertForbidden();
    }
}