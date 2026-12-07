<?php

namespace App\Policies;

use App\Models\Student;
use App\Models\User;
use App\Policies\Concerns\ChecksRayonAccess;

class StudentPolicy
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
    public function view(User $user, Student $student): bool
    {
        if ($user->isStudent()) {
            return $this->ownStudentId($user) === $student->id;
        }

        return $this->canAccessRayon($user, $student->rayon_id);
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
    public function update(User $user, Student $student): bool
    {
        return $this->canAccessRayon($user, $student->rayon_id);
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Student $student): bool
    {
        return $this->canAccessRayon($user, $student->rayon_id);
    }

    /**
     * Determine whether the user can manage the linked student account.
     *
     * Operator global mengelola akun siswa dari rayon mana pun;
     * admin rayon hanya siswa di rayonnya sendiri. Kemampuan ini
     * terpisah dari akses record operasional yang terikat konteks aktif.
     */
    public function manageStudentAccount(User $user, Student $student): bool
    {
        if ($user->isGlobalOperator()) {
            return true;
        }

        return $user->isRayonAdmin() && $student->rayon_id !== null && $student->rayon_id === $user->rayon_id;
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Student $student): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Student $student): bool
    {
        return false;
    }
}
