<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['kategori_id', 'tenant_id', 'nama', 'slug', 'deskripsi', 'alamat', 'latitude', 'longitude', 'jam_buka', 'jam_tutup', 'status'])]
class Destinasi extends Model
{
    public const STATUS_AKTIF = 'aktif';
    public const STATUS_NONAKTIF = 'nonaktif';

    protected $table = 'destinasi';

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_AKTIF);
    }

    /** Pemilik destinasi (null = destinasi katalog/demo tanpa pemilik). */
    /** @return BelongsTo<Mitra, $this> */
    public function mitra(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'tenant_id');
    }

    /** @return HasMany<JenisTiket, $this> */
    public function tiket(): HasMany
    {
        return $this->hasMany(JenisTiket::class, 'destinasi_id');
    }

    /** @return BelongsToMany<PaketWisata, $this> */
    public function paket(): BelongsToMany
    {
        return $this->belongsToMany(PaketWisata::class, 'paket_destinasi', 'destinasi_id', 'paket_id')
            ->withPivot('urutan')
            ->withTimestamps();
    }

    /** @return HasMany<GambarDestinasi, $this> */
    public function gambar(): HasMany
    {
        return $this->hasMany(GambarDestinasi::class, 'destinasi_id')->orderBy('urutan');
    }

    /** URL gambar sampul (butuh relasi `gambar` sudah di-load agar tidak N+1). */
    public function sampulUrl(): ?string
    {
        $gambar = $this->gambar->firstWhere('is_sampul', true) ?? $this->gambar->first();

        return $gambar?->url();
    }
}