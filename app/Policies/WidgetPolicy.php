<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Widget;

/**
 * Saved widgets are embed configurations owned by a group (PLAN §2 tier 2:
 * editors create new saved widgets). Every panel member can browse them and
 * create one; editing or deleting a widget takes membership in its group, or
 * global admin / curator standing. A widget with no group (imported from
 * LiveWhale without one) is managed by admins and curators only.
 *
 * Auto-discovered by Laravel (App\Models\Widget → App\Policies\WidgetPolicy),
 * so Filament's WidgetResource enforces it for navigation, list, create, edit
 * and delete without further wiring.
 */
class WidgetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_admin || $user->groups()->exists();
    }

    public function view(User $user, Widget $widget): bool
    {
        return $user->is_admin || $user->groups()->exists();
    }

    public function create(User $user): bool
    {
        return $user->is_admin || $user->groups()->exists();
    }

    public function update(User $user, Widget $widget): bool
    {
        return $this->canManage($user, $widget);
    }

    public function delete(User $user, Widget $widget): bool
    {
        return $this->canManage($user, $widget);
    }

    public function deleteAny(User $user): bool
    {
        return $user->is_admin || $user->isCurator();
    }

    private function canManage(User $user, Widget $widget): bool
    {
        return $user->is_admin || $user->isCurator() || $user->isMemberOf($widget->group_id);
    }
}
