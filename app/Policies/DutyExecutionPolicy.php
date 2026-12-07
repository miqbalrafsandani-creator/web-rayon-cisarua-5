<?php

namespace App\Policies;

use App\Models\DutyExecution;
use App\Models\User;
use App\Policies\Concerns\ChecksRayonAccess;

class DutyExecutionPolicy
{
    use ChecksRayonAccess;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->canManageRayon();
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, DutyExecution $dutyExecution): bool
    {
        if ($user->isStudent()) {
            return $this->ownStudentId($user) === $dutyExecution->siswa_id;
        }

        return $this->canAccessRayon($user, $dutyExecution->student?->rayon_id);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->canManageRayon();
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, DutyExecution $dutyExecution): bool
    {
        return $this->canAccessRayon($user, $dutyExecution->student?->rayon_id);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, DutyExecution $dutyExecution): bool
    {
        return $this->canAccessRayon($user, $dutyExecution->student?->rayon_id);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, DutyExecution $dutyExecution): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, DutyExecution $dutyExecution): bool
    {
        return false;
    }
}
