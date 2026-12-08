<?php

namespace App\Policies;

use App\Models\Rayon;
use App\Models\User;

class RayonPolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Rayon $rayon): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * Determine whether the user can view the account list of a rayon:
     * operator global untuk rayon mana pun, admin rayon hanya rayonnya.
     */
    public function viewRayon(User $user, Rayon $rayon): bool
    {
        if ($user->isGlobalOperator()) {
            return true;
        }

        return $user->isRayonAdmin() && $user->rayon_id === $rayon->id;
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Rayon $rayon): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Rayon $rayon): bool
    {
        return $user->isSuperAdmin();
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Rayon $rayon): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Rayon $rayon): bool
    {
        return false;
    }
}
