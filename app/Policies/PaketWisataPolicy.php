<?php

namespace App\Policies;

use App\Models\PaketWisata;
use App\Models\User;

/**
 * Lapisan kemampuan di atas pembatasan query (where tenant_id): pengguna harus mitra AKTIF
 * dan data harus milik mitranya sendiri.
 */
class PaketWisataPolicy
{
    public function create(User $user): bool
    {
        return $user->hasRole(User::ROLE_MITRA);
    }

    public function view(User $user, PaketWisata $model): bool
    {
        return $this->milikSendiri($user, $model);
    }

    public function update(User $user, PaketWisata $model): bool
    {
        return $this->milikSendiri($user, $model);
    }

    public function delete(User $user, PaketWisata $model): bool
    {
        return $this->milikSendiri($user, $model);
    }

    private function milikSendiri(User $user, PaketWisata $model): bool
    {
        return $user->hasRole(User::ROLE_MITRA)
            && $user->tenant_id !== null
            && (int) $user->tenant_id === (int) $model->tenant_id;
    }
}
