<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['tenant_id', 'kategori_id', 'nama', 'slug', 'deskripsi', 'durasi_hari', 'durasi_malam', 'harga', 'min_peserta', 'maks_peserta', 'status'])]
class PaketWisata extends Model
{
    use \App\Support\Tenancy\MilikMitra;
    
    public const STATUS_AKTIF = 'aktif';

    protected $table = 'paket_wisata';

    protected function casts(): array
    {
        return [
            'harga' => 'integer',
            'min_peserta' => 'integer',
            'maks_peserta' => 'integer',
        ];
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_AKTIF);
    }

    /** @return BelongsTo<Mitra, $this> */
    public function mitra(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'tenant_id');
    }

    /** @return BelongsTo<Kategori, $this> */
    public function kategori(): BelongsTo
    {
        return $this->belongsTo(Kategori::class, 'kategori_id');
    }

    /** @return BelongsToMany<Destinasi, $this> */
    public function destinasi(): BelongsToMany
    {
        return $this->belongsToMany(Destinasi::class, 'paket_destinasi', 'paket_id', 'destinasi_id')
            ->withPivot('urutan')
            ->withTimestamps()
            ->orderByPivot('urutan');
    }

    /** @return HasMany<JadwalPaket, $this> */
    public function jadwal(): HasMany
    {
        return $this->hasMany(JadwalPaket::class, 'paket_id');
    }

    /** @return list<string> Satu baris deskripsi = satu fasilitas. */
    public function fasilitas(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->deskripsi) ?: [])));
    }
}
