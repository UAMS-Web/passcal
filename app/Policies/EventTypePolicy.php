<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EventType;
use App\Models\User;

/**
 * Event types (and the audience / campus dimensions) are admin-controlled
 * (PLAN §2). Every panel member can browse them; adding, editing and deleting
 * is reserved for global admins (users.is_admin) and curators.
 *
 * Auto-discovered by Laravel (App\Models\EventType → App\Policies\
 * EventTypePolicy), so Filament's EventTypeResource enforces it for
 * navigation, list, create, edit and delete without further wiring.
 */
class EventTypePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_admin || $user->groups()->exists();
    }

    public function view(User $user, EventType $type): bool
    {
        return $user->is_admin || $user->groups()->exists();
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(User $user, EventType $type): bool
    {
        return $this->canManage($user);
    }

    public function delete(User $user, EventType $type): bool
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
