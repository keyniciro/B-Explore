<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengajuan penarikan saldo oleh mitra.
 *
 * `status`, `catatan_admin`, `diproses_oleh`, dan `diproses_pada` SENGAJA tidak fillable:
 * hanya DompetService yang boleh mengubahnya (lewat forceFill), bukan input form.
 *
 * Siklus status:
 *   diajukan -> selesai  (admin menyetujui; dana sudah/akan ditransfer manual ke rekening tujuan)
 *   diajukan -> ditolak  (admin menolak + alasan; dana dikembalikan ke saldo mitra)
 * Status 'diproses' tersedia di skema tetapi belum dipakai (disiapkan untuk integrasi payout otomatis).
 */
#[Fillable(['tenant_id', 'jumlah', 'rekening_tujuan'])]
class PencairanDana extends Model
{
    public const STATUS_DIAJUKAN = 'diajukan';

    public const STATUS_DIPROSES = 'diproses';

    public const STATUS_SELESAI = 'selesai';

    public const STATUS_DITOLAK = 'ditolak';

    protected $table = 'pencairan_dana';

    protected function casts(): array
    {
        return [
            'jumlah' => 'integer',
            'diproses_pada' => 'datetime',
        ];
    }

    /** @return BelongsTo<Mitra, $this> */
    public function mitra(): BelongsTo
    {
        return $this->belongsTo(Mitra::class, 'tenant_id');
    }

    /** @return BelongsTo<User, $this> */
    public function pemroses(): BelongsTo
    {
        return $this->belongsTo(User::class, 'diproses_oleh');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_DIAJUKAN => 'Menunggu persetujuan',
            self::STATUS_DIPROSES => 'Diproses',
            self::STATUS_SELESAI => 'Disetujui',
            self::STATUS_DITOLAK => 'Ditolak',
            default => ucfirst((string) $this->status),
        };
    }
}
