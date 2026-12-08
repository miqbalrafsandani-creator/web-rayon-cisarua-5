<?php

namespace App\Policies;

use App\Models\DutySchedule;
use App\Models\User;
use App\Policies\Concerns\ChecksRayonAccess;

class DutySchedulePolicy
{
    use ChecksRayonAccess;

    public function viewAny(User $user): bool
    {
        return $user->hasKnownRole();
    }

    public function view(User $user, DutySchedule $dutySchedule): bool
    {
        return $this->canViewRayonRecord($user, $dutySchedule->rayon_id);
    }

    public function create(User $user): bool
    {
        return $user->canManageRayon();
    }

    public function update(User $user, DutySchedule $dutySchedule): bool
    {
        return $this->canAccessRayon($user, $dutySchedule->rayon_id);
    }

    public function delete(User $user, DutySchedule $dutySchedule): bool
    {
        return $this->canAccessRayon($user, $dutySchedule->rayon_id);
    }

    public function restore(User $user, DutySchedule $dutySchedule): bool
    {
        return false;
    }

    public function forceDelete(User $user, DutySchedule $dutySchedule): bool
    {
        return false;
    }
}
