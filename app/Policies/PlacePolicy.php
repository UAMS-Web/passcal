<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Place;
use App\Models\User;

/**
 * Places are a shared lookup table: the event form offers preset places to
 * every group. Every panel member can browse them; adding, editing and
 * deleting is reserved for global admins (users.is_admin) and curators.
 *
 * Auto-discovered by Laravel (App\Models\Place → App\Policies\PlacePolicy),
 * so Filament's PlaceResource enforces it for navigation, list, create, edit
 * and delete without further wiring.
 */
class PlacePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_admin || $user->groups()->exists();
    }

    public function view(User $user, Place $place): bool
    {
        return $user->is_admin || $user->groups()->exists();
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(User $user, Place $place): bool
    {
        return $this->canManage($user);
    }

    public function delete(User $user, Place $place): bool
    {
        return $this->canManage($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->canManage($user);
    }

    private function canManage(User $user): bool
    {
        return $user->is_admin || $user->isCurator();
    }
}
