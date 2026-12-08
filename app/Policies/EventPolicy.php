<?php

namespace App\Policies;

use App\Models\Event;
use App\Models\User;
use App\Policies\Concerns\ChecksRayonAccess;

class EventPolicy
{
    use ChecksRayonAccess;

    public function viewAny(User $user): bool
    {
        return $user->hasKnownRole();
    }

    public function view(User $user, Event $event): bool
    {
        if ($user->canManageRayon()) {
            return $this->canAccessRayon($user, $event->rayon_id);
        }

        return $user->isStudent()
            && $event->is_published
            && $this->assignedRayonId($user) !== null
            && $this->assignedRayonId($user) === $event->rayon_id;
    }

    public function create(User $user): bool
    {
        return $user->canManageRayon();
    }

    public function update(User $user, Event $event): bool
    {
        return $this->canAccessRayon($user, $event->rayon_id);
    }

    public function delete(User $user, Event $event): bool
    {
        return $this->canAccessRayon($user, $event->rayon_id);
    }

    public function restore(User $user, Event $event): bool
    {
        return false;
    }

    public function forceDelete(User $user, Event $event): bool
    {
        return false;
    }
}
