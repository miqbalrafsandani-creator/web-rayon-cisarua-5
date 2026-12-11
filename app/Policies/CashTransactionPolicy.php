<?php

namespace App\Policies;

use App\Models\CashTransaction;
use App\Models\User;
use App\Policies\Concerns\ChecksRayonAccess;

class CashTransactionPolicy
{
    use ChecksRayonAccess;

    public function viewAny(User $user): bool
    {
        return $user->hasKnownRole();
    }

    public function view(User $user, CashTransaction $cashTransaction): bool
    {
        return $this->canViewRayonRecord($user, $cashTransaction->rayon_id);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, CashTransaction $cashTransaction): bool
    {
        return $this->canAccessRayon($user, $cashTransaction->rayon_id);
    }

    public function delete(User $user, CashTransaction $cashTransaction): bool
    {
        return $this->canAccessRayon($user, $cashTransaction->rayon_id);
    }

    public function restore(User $user, CashTransaction $cashTransaction): bool
    {
        return false;
    }

    public function forceDelete(User $user, CashTransaction $cashTransaction): bool
    {
        return false;
    }
}
