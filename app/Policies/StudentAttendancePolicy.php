<?php

namespace App\Policies;

use App\Models\StudentAttendance;
use App\Models\User;
use App\Policies\Concerns\ChecksRayonAccess;

class StudentAttendancePolicy
{
    use ChecksRayonAccess;

    public function viewAny(User $user): bool
    {
        return $user->canManageRayon() || $user->isStudent();
    }

    public function view(User $user, StudentAttendance $studentAttendance): bool
    {
        if ($user->isStudent()) {
            return $this->ownStudentId($user) === $studentAttendance->siswa_id;
        }

        return $this->canAccessRayon($user, $studentAttendance->student?->rayon_id);
    }

    public function create(User $user): bool
    {
        return $user->canManageRayon();
    }

    public function update(User $user, StudentAttendance $studentAttendance): bool
    {
        return $this->canAccessRayon($user, $studentAttendance->student?->rayon_id);
    }

    public function delete(User $user, StudentAttendance $studentAttendance): bool
    {
        return $this->canAccessRayon($user, $studentAttendance->student?->rayon_id);
    }

    public function restore(User $user, StudentAttendance $studentAttendance): bool
    {
        return false;
    }

    public function forceDelete(User $user, StudentAttendance $studentAttendance): bool
    {
        return false;
    }
}
