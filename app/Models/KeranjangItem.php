<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['pengguna_id', 'jenis_produk', 'produk_id', 'tanggal', 'jumlah', 'harga_saat_ditambah', 'nama_saat_ditambah'])]
class KeranjangItem extends Model
{
    public const JENIS_TIKET = 'tiket';

    public const JENIS_PAKET = 'paket';

    protected $table = 'keranjang_item';

    protected function casts(): array
    {
        return [
            'tanggal' => 'date:Y-m-d',
            'jumlah' => 'integer',
            'harga_saat_ditambah' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function pengguna(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pengguna_id');
    }
}