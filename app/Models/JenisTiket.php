<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['tenant_id', 'destinasi_id', 'nama', 'deskripsi', 'harga', 'kuota_harian', 'berlaku_dari', 'berlaku_sampai', 'status'])]
class JenisTiket extends Model
{
    use \App\Support\Tenancy\MilikMitra;
    
    public const STATUS_AKTIF = 'aktif';

    protected $table = 'jenis_tiket';

    protected function casts(): array
    {
        return [
            'harga' => 'integer',
            'kuota_harian' => 'integer',
            'berlaku_dari' => 'date:Y-m-d',
            'berlaku_sampai' => 'date:Y-m-d',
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

    /** @return BelongsTo<Destinasi, $this> */
    public function destinasi(): BelongsTo
    {
        return $this->belongsTo(Destinasi::class, 'destinasi_id');
    }

    /** Apakah tiket berlaku untuk tanggal kunjungan tertentu (Y-m-d). */
    public function berlakuPada(string $tanggal): bool
    {
        $hari = Carbon::parse($tanggal)->startOfDay();

        if ($this->berlaku_dari !== null && $hari->lt($this->berlaku_dari->copy()->startOfDay())) {
            return false;
        }

        if ($this->berlaku_sampai !== null && $hari->gt($this->berlaku_sampai->copy()->startOfDay())) {
            return false;
        }

        return true;
    }

    /** @return list<string> Satu baris deskripsi = satu fasilitas. */
    public function fasilitas(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->deskripsi) ?: [])));
    }
}