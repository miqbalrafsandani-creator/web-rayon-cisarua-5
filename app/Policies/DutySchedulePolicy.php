<?php

namespace App\Policies;

use App\Models\DutySchedule;
use App\Models\User;
use App\Policies\Concerns\ChecksRayonAccess;

class DutySchedulePolicy
{
    use ChecksRayonAccess;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasKnownRole();
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, DutySchedule $dutySchedule): bool
    {
        return $this->canViewRayonRecord($user, $dutySchedule->rayon_id);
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
    public function update(User $user, DutySchedule $dutySchedule): bool
    {
        return $this->canAccessRayon($user, $dutySchedule->rayon_id);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, DutySchedule $dutySchedule): bool
    {
        return $this->canAccessRayon($user, $dutySchedule->rayon_id);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, DutySchedule $dutySchedule): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, DutySchedule $dutySchedule): bool
    {
        return false;
    }
}
