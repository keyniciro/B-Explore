<?php

namespace App\Support\Tenancy;

use App\Models\Mitra;
use App\Models\User;
use RuntimeException;

/**
 * Menyimpan SATU mitra aktif selama satu request. Didaftarkan sebagai scoped() binding
 * agar tidak bocor antar request pada worker panjang.
 *
 * Hanya diisi di portal mitra (middleware SetMitraContext + booted() komponen Livewire).
 * Di luar itu context kosong, sehingga global scope tidak aktif.
 */
final class MitraContext
{
    private ?Mitra $mitra = null;

    public function set(Mitra $mitra): void
    {
        $this->mitra = $mitra;
    }

    /** Aktifkan context untuk pengguna login. 403 bila bukan mitra aktif. */
    public function aktifkanUntuk(?User $user): Mitra
    {
        abort_unless($user?->hasRole(User::ROLE_MITRA), 403);

        $mitra = $user->mitra;
        abort_if($mitra === null, 403);

        $this->mitra = $mitra;

        return $mitra;
    }

    public function clear(): void
    {
        $this->mitra = null;
    }

    public function has(): bool
    {
        return $this->mitra !== null;
    }

    public function mitra(): Mitra
    {
        return $this->mitra ?? throw new RuntimeException('MitraContext belum diisi.');
    }

    public function id(): int
    {
        return $this->mitra()->id;
    }

    public function idOrNull(): ?int
    {
        return $this->mitra?->id;
    }
}