<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// tenant_id SENGAJA tidak fillable: diisi server dari mitra yang sedang login.
#[Fillable(['destinasi_id', 'nama', 'deskripsi', 'harga', 'kuota_harian', 'berlaku_dari', 'berlaku_sampai', 'status'])]
class JenisTiket extends Model
{
    protected $table = 'jenis_tiket';

    protected function casts(): array
    {
        return [
            'harga' => 'integer',
            'kuota_harian' => 'integer',
            'berlaku_dari' => 'date',
            'berlaku_sampai' => 'date',
        ];
    }

    /** @return BelongsTo<Mitra, $this> */
    public function mitra(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'tenant_id');
    }

    /** @return BelongsTo<Destinasi, $this> */
    public function destinasi(): BelongsTo
    {
        return $this->belongsTo(Destinasi::class);
    }
}
