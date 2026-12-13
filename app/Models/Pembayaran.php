<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['pesanan_id', 'metode', 'referensi', 'snap_token', 'snap_redirect_url', 'jumlah_bayar', 'status', 'bukti_pembayaran', 'dibayar_pada', 'kedaluwarsa_pada'])]
class Pembayaran extends Model
{
    public const STATUS_MENUNGGU = 'menunggu';

    public const STATUS_BERHASIL = 'berhasil';

    public const STATUS_GAGAL = 'gagal';

    public const STATUS_KEDALUWARSA = 'kedaluwarsa';

    protected $table = 'pembayaran';

    protected function casts(): array
    {
        return [
            'jumlah_bayar' => 'integer',
            'dibayar_pada' => 'datetime',
            'kedaluwarsa_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<Pesanan, $this> */
    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'pesanan_id');
    }
}