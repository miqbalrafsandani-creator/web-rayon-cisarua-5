<?php

namespace App\Support;

use App\Models\Rayon;
use App\Models\User;

class CurrentRayon
{
    private ?Rayon $rayon = null;

    public function set(?Rayon $rayon): void
    {
        $this->rayon = $rayon;
    }

    public function get(): ?Rayon
    {
        return $this->rayon;
    }

    public function id(): ?int
    {
        return $this->rayon?->id;
    }

    /**
     * Tentukan rayon aktif untuk pengguna.
     *
     * Operator global (Super Admin dan Admin Pusat) mengikuti pilihan
     * rayon pada session; bila belum ada pilihan, dipakai rayon aktif
     * pertama. Bila pilihan session tidak valid atau mengarah ke rayon
     * nonaktif, operator global jatuh ke rayon aktif pertama yang sama
     * agar tidak terkunci — fallback tidak pernah memilih rayon
     * nonaktif, dan hanya menghasilkan null bila tidak ada rayon aktif
     * sama sekali. Admin rayon dan siswa mengikuti rayon yang ditetapkan
     * pada akun atau data siswanya; akun tanpa rayon (atau rayonnya
     * nonaktif) menghasilkan null.
     */
    public function resolveFor(User $user, mixed $selectedRayonId = null): ?Rayon
    {
        if ($user->isGlobalOperator()) {
            $selected = null;

            if ($selectedRayonId !== null && $selectedRayonId !== '' && is_numeric($selectedRayonId)) {
                $selected = Rayon::query()
                    ->whereKey((int) $selectedRayonId)
                    ->where('is_active', true)
                    ->first();
            }

            return $selected ?? Rayon::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->first();
        }

        $rayon = $user->rayon ?? $user->student?->rayon ?? $user->siswa?->rayon;

        return $rayon !== null && $rayon->is_active ? $rayon : null;
    }
}
