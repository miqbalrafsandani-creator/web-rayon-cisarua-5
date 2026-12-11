<?php

namespace App\Policies\Concerns;

use App\Models\User;

trait ChecksRayonAccess
{
    protected function canAccessRayon(User $user, ?int $recordRayonId): bool
    {
        if (! $user->hasKnownRole() || $recordRayonId === null) {
            return false;
        }

        return $user->isAdmin() && $user->rayon_id === $recordRayonId;
    }

    protected function assignedRayonId(User $user): ?int
    {
        return $user->rayon_id ?? $user->student?->rayon_id ?? $user->siswa?->rayon_id;
    }

    protected function canViewRayonRecord(User $user, ?int $recordRayonId): bool
    {
        if (! $user->hasKnownRole() || $recordRayonId === null) {
            return false;
        }

        if ($user->isAdmin()) {
            return $this->canAccessRayon($user, $recordRayonId);
        }

        return $user->isStudent() && $this->assignedRayonId($user) === $recordRayonId;
    }

    protected function ownStudentId(User $user): ?int
    {
        return $user->student?->id ?? $user->siswa_id;
    }
}
