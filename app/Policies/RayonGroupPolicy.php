<?php

namespace App\Policies;

use App\Models\RayonGroup;
use App\Models\User;

class RayonGroupPolicy
{
    public function viewGroup(User $user, RayonGroup $rayonGroup): bool
    {
        return $user->isAdmin() && $user->rayon?->rayon_group_id === $rayonGroup->id;
    }
}
