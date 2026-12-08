<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->canManageRayon();
    }

    public function view(User $user, User $model): bool
    {
        if ($user->is($model)) {
            return true;
        }

        return $this->canManageAccount($user, $model);
    }

    public function create(User $user): bool
    {
        return $user->isGlobalOperator();
    }

    public function createSuperAdmin(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function createCentralAdmin(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function createRayonAdmin(User $user): bool
    {
        return $user->isGlobalOperator();
    }

    public function assignRayon(User $user, User $model): bool
    {
        return $user->isSuperAdmin()
            && $model->isStudent()
            && $model->rayon_id === null
            && $model->siswa_id === null
            && ! $model->student()->exists();
    }

    public function update(User $user, User $model): bool
    {
        return $this->canManageAccount($user, $model);
    }

    public function delete(User $user, User $model): bool
    {
        return $user->isSuperAdmin() && ! $user->is($model);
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
        if ($actor->is($target)) {
            return false;
        }

        if ($actor->isSuperAdmin()) {
            return true;
        }

        if ($actor->isCentralAdmin()) {
            return in_array($target->role, ['admin', 'student'], true);
        }

        if ($actor->isRayonAdmin()) {
            return $target->isStudent() && $target->rayon_id === $actor->rayon_id;
        }

        return false;
    }
}
