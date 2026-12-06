<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['nomor_pesanan', 'pengguna_id', 'status', 'subtotal', 'biaya_layanan', 'total_bayar', 'catatan', 'dibayar_pada'])]
class Pesanan extends Model
{
    public const STATUS_MENUNGGU_PEMBAYARAN = 'menunggu_pembayaran';

    public const STATUS_DIBAYAR = 'dibayar';

    public const STATUS_DIPROSES = 'diproses';

    public const STATUS_SELESAI = 'selesai';

    public const STATUS_DIBATALKAN = 'dibatalkan';

    public const STATUS_KEDALUWARSA = 'kedaluwarsa';

    protected $table = 'pesanan';

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'biaya_layanan' => 'integer',
            'total_bayar' => 'integer',
            'dibayar_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pengguna_id');
    }

    /** @return HasMany<PesananMitra, $this> */
    public function mitraPesanan(): HasMany
    {
        return $this->hasMany(PesananMitra::class, 'pesanan_id');
    }

    /** @return HasOne<Pembayaran, $this> */
    public function pembayaran(): HasOne
    {
        return $this->hasOne(Pembayaran::class, 'pesanan_id');
    }

    public function statusLabel(): string
    {
        return ucfirst(str_replace('_', ' ', $this->status));
    }
}