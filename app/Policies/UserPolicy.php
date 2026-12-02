<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * User accounts carry the global `is_admin` flag and the login password, so
 * managing them is reserved for global admins (users.is_admin). Group roles,
 * including the group-scoped admin role, grant nothing here.
 *
 * Auto-discovered by Laravel (App\Models\User → App\Policies\UserPolicy), so
 * Filament's UserResource enforces it for navigation, list, create, edit and
 * delete without further wiring.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->is_admin;
    }

    public function view(User $user, User $account): bool
    {
        return (bool) $user->is_admin;
    }

    public function create(User $user): bool
    {
        return (bool) $user->is_admin;
    }

    public function update(User $user, User $account): bool
    {
        return (bool) $user->is_admin;
    }

    public function delete(User $user, User $account): bool
    {
        return (bool) $user->is_admin;
    }

    public function deleteAny(User $user): bool
    {
        return (bool) $user->is_admin;
    }
}
