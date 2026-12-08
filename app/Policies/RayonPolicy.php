<?php

namespace App\Policies;

use App\Models\Rayon;
use App\Models\User;

class RayonPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, Rayon $rayon): bool
    {
        return $user->isSuperAdmin();
    }

    public function viewRayon(User $user, Rayon $rayon): bool
    {
        if ($user->isGlobalOperator()) {
            return true;
        }

        return $user->isRayonAdmin() && $user->rayon_id === $rayon->id;
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, Rayon $rayon): bool
    {
        return $user->isSuperAdmin();
    }

    public function delete(User $user, Rayon $rayon): bool
    {
        return $user->isSuperAdmin();
    }

    public function restore(User $user, Rayon $rayon): bool
    {
        return false;
    }

    public function forceDelete(User $user, Rayon $rayon): bool
    {
        return false;
    }
}
