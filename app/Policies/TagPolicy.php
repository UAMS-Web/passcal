<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Tag;
use App\Models\User;

/**
 * Tags are group-local or global (groups.id null). Every panel member can
 * browse them and create one; editing or deleting a tag takes membership in
 * its group, or global admin / curator standing. Global tags are shared by
 * every calendar, so admins and curators alone manage them.
 *
 * Auto-discovered by Laravel (App\Models\Tag → App\Policies\TagPolicy), so
 * Filament's TagResource enforces it for navigation, list, create, edit and
 * delete without further wiring.
 */
class TagPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_admin || $user->groups()->exists();
    }

    public function view(User $user, Tag $tag): bool
    {
        return $user->is_admin || $user->groups()->exists();
    }

    public function create(User $user): bool
    {
        return $user->is_admin || $user->groups()->exists();
    }

    public function update(User $user, Tag $tag): bool
    {
        return $this->canManage($user, $tag);
    }

    public function delete(User $user, Tag $tag): bool
    {
        return $this->canManage($user, $tag);
    }

    public function deleteAny(User $user): bool
    {
        return $user->is_admin || $user->isCurator();
    }

    private function canManage(User $user, Tag $tag): bool
    {
        return $user->is_admin || $user->isCurator() || $user->isMemberOf($tag->group_id);
    }
}
