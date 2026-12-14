<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saldo terkini satu mitra (1 baris per mitra; primary key = tenant_id).
 * Saldo HANYA boleh berubah lewat App\Support\Keuangan\DompetService supaya setiap
 * perubahan tercatat di transaksi_dompet.
 */
#[Fillable(['tenant_id', 'saldo'])]
class DompetMitra extends Model
{
    protected $table = 'dompet_mitra';

    protected $primaryKey = 'tenant_id';

    public $incrementing = false;

    protected function casts(): array
    {
        return [
            'saldo' => 'integer',
        ];
    }

    /** @return BelongsTo<Mitra, $this> */
    public function mitra(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'tenant_id');
    }
}
