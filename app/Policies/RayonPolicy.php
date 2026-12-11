<?php

namespace App\Policies;

use App\Models\Rayon;
use App\Models\User;

class RayonPolicy
{
    public function viewRayon(User $user, Rayon $rayon): bool
    {
        return $user->isAdmin() && $user->rayon_id === $rayon->id;
    }
}
