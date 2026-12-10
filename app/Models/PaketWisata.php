<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

// tenant_id & slug SENGAJA tidak fillable: diisi server.
#[Fillable(['kategori_id', 'nama', 'deskripsi', 'durasi_hari', 'durasi_malam', 'harga', 'min_peserta', 'maks_peserta', 'status'])]
class PaketWisata extends Model
{
    protected $table = 'paket_wisata';

    protected function casts(): array
    {
        return [
            'durasi_hari' => 'integer',
            'durasi_malam' => 'integer',
            'harga' => 'integer',
            'min_peserta' => 'integer',
            'maks_peserta' => 'integer',
        ];
    }

    /** @return BelongsTo<Mitra, $this> */
    public function mitra(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'tenant_id');
    }

    /** @return BelongsTo<Kategori, $this> */
    public function kategori(): BelongsTo
    {
        return $this->belongsTo(Kategori::class);
    }

    /** @return BelongsToMany<Destinasi, $this> */
    public function destinasi(): BelongsToMany
    {
        return $this->belongsToMany(Destinasi::class, 'paket_destinasi', 'paket_id', 'destinasi_id')
            ->withPivot('urutan')
            ->withTimestamps()
            ->orderBy('paket_destinasi.urutan');
    }
}
