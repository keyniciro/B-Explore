<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['paket_id', 'tanggal_berangkat', 'kuota', 'kuota_terisi', 'status'])]
class JadwalPaket extends Model
{
    public const STATUS_DIBUKA = 'dibuka';

    public const STATUS_PENUH = 'penuh';

    public const STATUS_DITUTUP = 'ditutup';

    protected $table = 'jadwal_paket';

    protected function casts(): array
    {
        return [
            'tanggal_berangkat' => 'date:Y-m-d',
            'kuota' => 'integer',
            'kuota_terisi' => 'integer',
        ];
    }

    /** @return BelongsTo<PaketWisata, $this> */
    public function paket(): BelongsTo
    {
        return $this->belongsTo(PaketWisata::class, 'paket_id');
    }

    public function sisaKuota(): int
    {
        return max(0, $this->kuota - $this->kuota_terisi);
    }
}