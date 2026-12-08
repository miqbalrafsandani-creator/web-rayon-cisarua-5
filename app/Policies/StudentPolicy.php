<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\User;
use App\Policies\Concerns\ChecksRayonAccess;

class StudentPolicy
{
    use ChecksRayonAccess;

    public function viewAny(User $user): bool
    {

        return $user->hasKnownRole();
    }

    public function view(User $user, Student $student): bool
    {
        return $this->canViewRayonRecord($user, $student->rayon_id);
    }

    public function create(User $user): bool
    {
        return $user->canManageRayon();
    }

    public function update(User $user, Student $student): bool
    {
        return $this->canAccessRayon($user, $student->rayon_id);
    }

    public function delete(User $user, Student $student): bool
    {
        return $this->canAccessRayon($user, $student->rayon_id);
    }

    public function manageStudentAccount(User $user, Student $student): bool
    {
        if ($user->isGlobalOperator()) {
            return true;
        }

        return $user->isRayonAdmin() && $student->rayon_id !== null && $student->rayon_id === $user->rayon_id;
    }

    public function restore(User $user, Student $student): bool
    {
        return false;
    }

    public function forceDelete(User $user, Student $student): bool
    {
        return false;
    }
}
