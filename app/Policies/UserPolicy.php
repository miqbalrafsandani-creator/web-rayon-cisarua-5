<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, User $model): bool
    {
        if ($user->is($model)) {
            return true;
        }

        return $this->canManageAccount($user, $model);
    }

    public function update(User $user, User $model): bool
    {
        return $this->canManageAccount($user, $model);
    }

    public function delete(User $user, User $model): bool
    {
        return $this->canManageAccount($user, $model);
    }

    public function restore(User $user, User $model): bool
    {
        return false;
    }

    public function forceDelete(User $user, User $model): bool
    {
        return false;
    }

    private function canManageAccount(User $actor, User $target): bool
    {
        if (! $actor->is($target) && $actor->isAdmin()) {
            $targetRayonId = $target->rayon_id
                ?? $target->student?->rayon_id
                ?? $target->siswa?->rayon_id;

            return $target->isStudent()
                && $targetRayonId !== null
                && $targetRayonId === $actor->rayon_id;
        }

        return false;
    }
}
