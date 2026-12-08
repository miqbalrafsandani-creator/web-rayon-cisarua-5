<?php

namespace App\Policies;

use App\Models\Schedule;
use App\Models\User;
use App\Policies\Concerns\ChecksRayonAccess;

class SchedulePolicy
{
    use ChecksRayonAccess;

    public function viewAny(User $user): bool
    {
        return $user->hasKnownRole();
    }

    public function view(User $user, Schedule $schedule): bool
    {
        return $this->canViewRayonRecord($user, $schedule->rayon_id);
    }

    public function create(User $user): bool
    {
        return $user->canManageRayon();
    }

    public function update(User $user, Schedule $schedule): bool
    {
        return $this->canAccessRayon($user, $schedule->rayon_id);
    }

    public function delete(User $user, Schedule $schedule): bool
    {
        return $this->canAccessRayon($user, $schedule->rayon_id);
    }

    public function restore(User $user, Schedule $schedule): bool
    {
        return false;
    }

    public function forceDelete(User $user, Schedule $schedule): bool
    {
        return false;
    }
}
