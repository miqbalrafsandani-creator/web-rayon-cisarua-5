<?php

namespace App\Policies\Concerns;

use App\Models\User;
use App\Support\CurrentRayon;

trait ChecksRayonAccess
{
    /**
     * Apakah pengguna pengelola boleh mengakses record pada rayon tertentu?
     *
     * Admin rayon hanya pada rayon miliknya. Super Admin hanya pada rayon
     * yang sedang aktif di konteknya (session), bukan semua rayon.
     */
    protected function canAccessRayon(User $user, ?int $recordRayonId): bool
    {
        if ($recordRayonId === null) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return app(CurrentRayon::class)->id() === $recordRayonId;
        }

        return $user->isRayonAdmin() && $user->rayon_id === $recordRayonId;
    }

    /**
     * Rayon tetap yang melekat pada akun pengguna (admin rayon/siswa).
     */
    protected function assignedRayonId(User $user): ?int
    {
        return $user->rayon_id ?? $user->student?->rayon_id ?? $user->siswa?->rayon_id;
    }

    /**
     * Apakah pengguna boleh melihat record rayon (pengelola ter-scope,
     * atau siswa dalam rayonnya sendiri).
     */
    protected function canViewRayonRecord(User $user, ?int $recordRayonId): bool
    {
        if ($recordRayonId === null) {
            return false;
        }

        if ($user->canManageRayon()) {
            return $this->canAccessRayon($user, $recordRayonId);
        }

        return $this->assignedRayonId($user) === $recordRayonId;
    }

    /**
     * ID record siswa milik pengguna yang sedang login, bila ada.
     */
    protected function ownStudentId(User $user): ?int
    {
        return $user->student?->id ?? $user->siswa_id;
    }
}
