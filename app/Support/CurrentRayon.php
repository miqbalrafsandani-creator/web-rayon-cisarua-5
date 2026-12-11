<?php

namespace App\Support;

use App\Models\Rayon;
use App\Models\User;

class CurrentRayon
{
    private ?Rayon $rayon = null;

    public function set(?Rayon $rayon): void
    {
        $this->rayon = $rayon;
    }

    public function get(): ?Rayon
    {
        return $this->rayon;
    }

    public function id(): ?int
    {
        return $this->rayon?->id;
    }

    public function resolveFor(User $user): ?Rayon
    {
        $rayon = $user->rayon ?? $user->student?->rayon ?? $user->siswa?->rayon;

        return $rayon !== null && $rayon->is_active ? $rayon : null;
    }
}
