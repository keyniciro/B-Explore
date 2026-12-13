<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['tenant_id', 'tipe', 'jumlah', 'saldo_setelah', 'keterangan', 'pesanan_mitra_id', 'pencairan_id'])]
class TransaksiDompet extends Model
{
    public const TIPE_KREDIT = 'kredit';

    public const TIPE_DEBIT = 'debit';

    protected $table = 'transaksi_dompet';

    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'saldo_setelah' => 'integer',
        ];
    }

    /** @return BelongsTo<Mitra, $this> */
    public function mitra(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'tenant_id');
    }

    /** @return BelongsTo<PesananMitra, $this> */
    public function pesananMitra(): BelongsTo
    {
        return $this->belongsTo(PesananMitra::class, 'pesanan_mitra_id');
    }

    /** @return BelongsTo<PencairanDana, $this> */
    public function pencairan(): BelongsTo
    {
        return $this->belongsTo(PencairanDana::class, 'pencairan_id');
    }
}
