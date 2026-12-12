<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['pesanan_id', 'tenant_id', 'status', 'subtotal', 'persentase_komisi_snapshot', 'nominal_komisi', 'nominal_diterima_mitra'])]
class PesananMitra extends Model
{
    use \App\Support\Tenancy\MilikMitra;

    public const STATUS_MENUNGGU = 'menunggu';

    public const STATUS_DIPROSES = 'diproses';

    public const STATUS_SELESAI = 'selesai';

    public const STATUS_DIBATALKAN = 'dibatalkan';

    protected $table = 'pesanan_mitra';

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'persentase_komisi_snapshot' => 'decimal:2',
            'nominal_komisi' => 'integer',
            'nominal_diterima_mitra' => 'integer',
        ];
    }

    /** @return BelongsTo<Pesanan, $this> */
    public function pesanan(): BelongsTo
    {
        return $this->belongsTo(Pesanan::class, 'pesanan_id');
    }

    /** @return BelongsTo<Mitra, $this> */
    public function mitra(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'tenant_id');
    }

    /** @return HasMany<ItemPesanan, $this> */
    public function item(): HasMany
    {
        return $this->hasMany(ItemPesanan::class, 'pesanan_mitra_id');
    }
}