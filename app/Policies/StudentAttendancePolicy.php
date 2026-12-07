<?php

namespace App\Policies;

use App\Models\StudentAttendance;
use App\Models\User;
use App\Policies\Concerns\ChecksRayonAccess;

class StudentAttendancePolicy
{
    use ChecksRayonAccess;

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->canManageRayon() || $user->isStudent();
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, StudentAttendance $studentAttendance): bool
    {
        if ($user->isStudent()) {
            return $this->ownStudentId($user) === $studentAttendance->siswa_id;
        }

        return $this->canAccessRayon($user, $studentAttendance->student?->rayon_id);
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
    public function update(User $user, StudentAttendance $studentAttendance): bool
    {
        return $this->canAccessRayon($user, $studentAttendance->student?->rayon_id);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, StudentAttendance $studentAttendance): bool
    {
        return $this->canAccessRayon($user, $studentAttendance->student?->rayon_id);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, StudentAttendance $studentAttendance): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, StudentAttendance $studentAttendance): bool
    {
        return false;
    }
}
