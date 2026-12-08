<?php

namespace App\Policies;

use App\Models\RayonGroup;
use App\Models\User;

class RayonGroupPolicy
{
    /**
     * Determine whether the user can view a rayon group's account pages:
     * operator global untuk kelompok mana pun, admin rayon hanya untuk
     * kelompok yang memuat rayon miliknya.
     */
    public function viewGroup(User $user, RayonGroup $rayonGroup): bool
    {
        if ($user->isGlobalOperator()) {
            return true;
        }

        return $user->isRayonAdmin() && $user->rayon?->rayon_group_id === $rayonGroup->id;
    }
}
