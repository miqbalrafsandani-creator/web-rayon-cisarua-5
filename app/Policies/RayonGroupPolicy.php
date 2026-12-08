<?php

namespace App\Policies;

use App\Models\RayonGroup;
use App\Models\User;

class RayonGroupPolicy
{
    public function viewGroup(User $user, RayonGroup $rayonGroup): bool
    {
        if ($user->isGlobalOperator()) {
            return true;
        }

        return $user->isRayonAdmin() && $user->rayon?->rayon_group_id === $rayonGroup->id;
    }
}
