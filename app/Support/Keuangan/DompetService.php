<?php

namespace App\Support\Keuangan;

use App\Models\DompetMitra;
use App\Models\PencairanDana;
use App\Models\PesananMitra;
use App\Models\TransaksiDompet;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Satu-satunya pintu perubahan saldo dompet mitra (shared kernel: dipakai modul Wisatawan saat
 * checkout, modul Mitra saat mengajukan penarikan, dan modul Admin saat memutuskan penarikan).
 *
 * Aturan:
 *  - Setiap perubahan saldo = SATU baris transaksi_dompet (saldo_setelah = snapshot audit).
 *  - Baris dompet dikunci (lockForUpdate) selama perubahan, jadi dua proses bersamaan tidak
 *    saling menimpa dan saldo tidak bisa minus.
 *  - Dana ditahan (didebit) saat pengajuan; ditolak => dikembalikan; disetujui => tetap terdebit.
 *  - Method keputusan admin mengembalikan false bila status sudah berubah (diproses admin lain).
 */
final class DompetService
{
    public const MIN_PENCAIRAN = 50_000;

    public function saldo(int $tenantId): int
    {
        return (int) (DompetMitra::query()->whereKey($tenantId)->value('saldo') ?? 0);
    }

    /**
     * Kredit hasil penjualan (nominal_diterima_mitra) ke dompet mitra.
     * Idempoten: satu pesanan_mitra hanya bisa dikredit sekali. Mengembalikan false bila dilewati.
     */
    public function kreditDariPesanan(PesananMitra $pesananMitra): bool
    {
        $nominal = (int) $pesananMitra->nominal_diterima_mitra;
        if ($nominal <= 0) {
            return false;
        }

        return DB::transaction(function () use ($pesananMitra, $nominal): bool {
            $dompet = $this->kunciDompet((int) $pesananMitra->tenant_id);

            $sudahDikredit = TransaksiDompet::query()
                ->where('pesanan_mitra_id', $pesananMitra->id)
                ->where('tipe', TransaksiDompet::TIPE_KREDIT)
                ->exists();
            if ($sudahDikredit) {
                return false;
            }

            $nomor = $pesananMitra->pesanan()->value('nomor_pesanan');
            $this->catat(
                $dompet,
                TransaksiDompet::TIPE_KREDIT,
                $nominal,
                'Penjualan pesanan '.($nomor ?? '#'.$pesananMitra->pesanan_id),
                pesananMitraId: (int) $pesananMitra->id,
            );

            return true;
        });
    }

    /**
     * Mitra mengajukan penarikan. Dana langsung ditahan (didebit) agar tidak bisa ditarik dua kali.
     *
     * @throws InvalidArgumentException bila tidak memenuhi syarat (pesan siap tampil)
     */
    public function ajukanPencairan(int $tenantId, int $jumlah, string $rekeningTujuan): PencairanDana
    {
        if ($jumlah < self::MIN_PENCAIRAN) {
            throw new InvalidArgumentException('Minimal penarikan Rp '.number_format(self::MIN_PENCAIRAN, 0, ',', '.').'.');
        }

        return DB::transaction(function () use ($tenantId, $jumlah, $rekeningTujuan): PencairanDana {
            $dompet = $this->kunciDompet($tenantId);

            $masihMenunggu = PencairanDana::query()
                ->where('tenant_id', $tenantId)
                ->where('status', PencairanDana::STATUS_DIAJUKAN)
                ->exists();
            if ($masihMenunggu) {
                throw new InvalidArgumentException('Masih ada pengajuan penarikan yang menunggu persetujuan admin.');
            }

            if ($jumlah > $dompet->saldo) {
                throw new InvalidArgumentException('Saldo tidak mencukupi.');
            }

            $pencairan = new PencairanDana;
            $pencairan->forceFill([
                'tenant_id' => $tenantId,
                'jumlah' => $jumlah,
                'rekening_tujuan' => $rekeningTujuan,
                'status' => PencairanDana::STATUS_DIAJUKAN,
            ])->save();

            $this->catat(
                $dompet,
                TransaksiDompet::TIPE_DEBIT,
                $jumlah,
                "Penarikan dana #{$pencairan->id} (menunggu persetujuan)",
                pencairanId: (int) $pencairan->id,
            );

            return $pencairan;
        });
    }

    /** diajukan -> selesai. Saldo tidak berubah lagi (sudah ditahan saat pengajuan). */
    public function setujuiPencairan(int $pencairanId, User $admin, ?string $catatan = null): bool
    {
        $this->pastikanAdmin($admin);

        return DB::transaction(function () use ($pencairanId, $admin, $catatan): bool {
            $pencairan = PencairanDana::query()->lockForUpdate()->find($pencairanId);
            if ($pencairan === null || $pencairan->status !== PencairanDana::STATUS_DIAJUKAN) {
                return false;
            }

            $pencairan->forceFill([
                'status' => PencairanDana::STATUS_SELESAI,
                'catatan_admin' => $catatan !== null && $catatan !== '' ? $catatan : null,
                'diproses_oleh' => $admin->id,
                'diproses_pada' => now(),
            ])->save();

            return true;
        });
    }

    /** diajukan -> ditolak. Dana yang ditahan dikembalikan ke saldo mitra. */
    public function tolakPencairan(int $pencairanId, string $catatan, User $admin): bool
    {
        $this->pastikanAdmin($admin);

        return DB::transaction(function () use ($pencairanId, $catatan, $admin): bool {
            $pencairan = PencairanDana::query()->lockForUpdate()->find($pencairanId);
            if ($pencairan === null || $pencairan->status !== PencairanDana::STATUS_DIAJUKAN) {
                return false;
            }

            $pencairan->forceFill([
                'status' => PencairanDana::STATUS_DITOLAK,
                'catatan_admin' => $catatan,
                'diproses_oleh' => $admin->id,
                'diproses_pada' => now(),
            ])->save();

            $dompet = $this->kunciDompet((int) $pencairan->tenant_id);
            $this->catat(
                $dompet,
                TransaksiDompet::TIPE_KREDIT,
                (int) $pencairan->jumlah,
                "Pengembalian dana penarikan #{$pencairan->id} (ditolak)",
                pencairanId: (int) $pencairan->id,
            );

            return true;
        });
    }

    /** Buat baris dompet bila belum ada (aman balapan), lalu kunci untuk diubah. */
    private function kunciDompet(int $tenantId): DompetMitra
    {
        DompetMitra::query()->insertOrIgnore([
            'tenant_id' => $tenantId,
            'saldo' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DompetMitra::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();
    }

    private function catat(
        DompetMitra $dompet,
        string $tipe,
        int $jumlah,
        string $keterangan,
        ?int $pesananMitraId = null,
        ?int $pencairanId = null,
    ): void {
        $saldoBaru = $tipe === TransaksiDompet::TIPE_KREDIT
            ? $dompet->saldo + $jumlah
            : $dompet->saldo - $jumlah;

        $dompet->forceFill(['saldo' => $saldoBaru])->save();

        TransaksiDompet::create([
            'tenant_id' => $dompet->tenant_id,
            'tipe' => $tipe,
            'jumlah' => $jumlah,
            'saldo_setelah' => $saldoBaru,
            'keterangan' => mb_substr($keterangan, 0, 255),
            'pesanan_mitra_id' => $pesananMitraId,
            'pencairan_id' => $pencairanId,
        ]);
    }

    private function pastikanAdmin(User $admin): void
    {
        abort_unless($admin->hasRole(User::ROLE_ADMIN), 403);
    }
}
