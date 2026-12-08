<?php

use App\Models\Mitra;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component {
    /** aktif | pending | ditolak | nonaktif, atau null bila akun bukan mitra. */
    public function status(): ?string
    {
        $user = Auth::user();

        if ($user === null || $user->role !== User::ROLE_MITRA) {
            return null;
        }

        return $user->mitra?->status;
    }
}; ?>

<div wire:poll.10s class="flex items-center">
    @php($status = $this->status())

    @if ($status === Mitra::STATUS_AKTIF)
        <a href="{{ route('mitra.dashboard') }}"
           class="text-sm font-medium text-emerald-700 hover:underline"
           data-test="kelola-mitra-link">
            Kelola Mitra
        </a>
    @elseif ($status === Mitra::STATUS_PENDING)
        <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-medium text-amber-800" data-test="mitra-pending-badge">
            Mitra: menunggu verifikasi
        </span>
    @elseif ($status === Mitra::STATUS_DITOLAK)
        <span class="rounded-full bg-rose-100 px-2.5 py-1 text-xs font-medium text-rose-800" data-test="mitra-ditolak-badge">
            Pengajuan mitra ditolak
        </span>
    @elseif ($status === Mitra::STATUS_NONAKTIF)
        <span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700" data-test="mitra-nonaktif-badge">
            Mitra nonaktif
        </span>
    @endif
</div>