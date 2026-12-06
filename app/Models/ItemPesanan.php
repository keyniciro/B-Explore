<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'pesanan_mitra_id', 'jenis_produk', 'jenis_tiket_id', 'paket_id', 'jadwal_paket_id',
    'nama_produk_snapshot', 'harga_satuan_snapshot', 'jumlah', 'subtotal', 'tanggal_kunjungan',
])]
class ItemPesanan extends Model
{
    protected $table = 'item_pesanan';

    protected function casts(): array
    {
        return [
            'harga_satuan_snapshot' => 'integer',
            'jumlah' => 'integer',
            'subtotal' => 'integer',
            'tanggal_kunjungan' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<PesananMitra, $this> */
    public function pesananMitra(): BelongsTo
    {
        return $this->belongsTo(PesananMitra::class, 'pesanan_mitra_id');
    }
}