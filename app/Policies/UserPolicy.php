<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->isGlobalOperator();
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, User $model): bool
    {
        if ($user->is($model)) {
            return true;
        }

        return $this->canManageAccount($user, $model);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->isGlobalOperator();
    }

    /**
     * Determine whether the user can create a Super Admin account.
     */
    public function createSuperAdmin(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * Determine whether the user can create a Central Admin account.
     */
    public function createCentralAdmin(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * Determine whether the user can create a Rayon Admin account.
     */
    public function createRayonAdmin(User $user): bool
    {
        return $user->isGlobalOperator();
    }

    /**
     * Determine whether the user can assign a rayon to an orphan student account.
     */
    public function assignRayon(User $user, User $model): bool
    {
        return $user->isSuperAdmin()
            && $model->isStudent()
            && $model->rayon_id === null
            && $model->siswa_id === null
            && ! $model->student()->exists();
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, User $model): bool
    {
        return $this->canManageAccount($user, $model);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, User $model): bool
    {
        return $user->isSuperAdmin() && ! $user->is($model);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, User $model): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, User $model): bool
    {
        return false;
    }

    /**
     * Hierarki pengelolaan akun berdasarkan role aktor dan role sasaran.
     * Aktor tidak pernah mengelola akunnya sendiri melalui jalur ini.
     */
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
