<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Group;
use App\Models\User;

/**
 * Groups are the organizational unit every role is scoped by, so changing one
 * is an elevated function. Global admins (users.is_admin) create, edit and
 * delete groups; curators may also edit, which keeps the membership panel on
 * the edit page (UsersRelationManager) reachable for them. Editors and
 * publishers have no access to this resource.
 *
 * Auto-discovered by Laravel (App\Models\Group → App\Policies\GroupPolicy), so
 * Filament's GroupResource enforces it for navigation, list, create, edit and
 * delete without further wiring.
 */
class GroupPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canManage($user);
    }

    public function view(User $user, Group $group): bool
    {
        return $this->canManage($user);
    }

    public function create(User $user): bool
    {
        return (bool) $user->is_admin;
    }

    public function update(User $user, Group $group): bool
    {
        return $this->canManage($user);
    }

    public function delete(User $user, Group $group): bool
    {
        return (bool) $user->is_admin;
    }

    public function deleteAny(User $user): bool
    {
        return (bool) $user->is_admin;
    }

    private function canManage(User $user): bool
    {
        return $user->is_admin || $user->isCurator();
    }
}
