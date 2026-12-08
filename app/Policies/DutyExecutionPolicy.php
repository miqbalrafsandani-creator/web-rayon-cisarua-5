<?php

namespace App\Policies;

use App\Models\DutyExecution;
use App\Models\User;
use App\Policies\Concerns\ChecksRayonAccess;

class DutyExecutionPolicy
{
    use ChecksRayonAccess;

    public function viewAny(User $user): bool
    {
        return $user->canManageRayon();
    }

    public function view(User $user, DutyExecution $dutyExecution): bool
    {
        if ($user->isStudent()) {
            return $this->ownStudentId($user) === $dutyExecution->siswa_id;
        }

        return $this->canAccessRayon($user, $dutyExecution->student?->rayon_id);
    }

    public function create(User $user): bool
    {
        return $user->canManageRayon();
    }

    public function update(User $user, DutyExecution $dutyExecution): bool
    {
        return $this->canAccessRayon($user, $dutyExecution->student?->rayon_id);
    }

    public function delete(User $user, DutyExecution $dutyExecution): bool
    {
        return $this->canAccessRayon($user, $dutyExecution->student?->rayon_id);
    }

    public function restore(User $user, DutyExecution $dutyExecution): bool
    {
        return false;
    }

    public function forceDelete(User $user, DutyExecution $dutyExecution): bool
    {
        return false;
    }
}
