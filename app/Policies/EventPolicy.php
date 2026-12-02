<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Event;
use App\Models\User;

/**
 * Group-scoped roles, mirroring LiveWhale's model (PLAN §2):
 *   editor    — create/edit events in their groups; cannot publish
 *   publisher — editor + publish (still subject to the a11y hard block)
 *   curator   — publisher + act across all groups they can see
 *   admin     — everything (group-scoped); users.is_admin = global admin
 */
class EventPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_admin || $user->groups()->exists();
    }

    public function view(User $user, Event $event): bool
    {
        return $user->is_admin || $this->roleIn($user, $event) !== null || $this->isCurator($user);
    }

    public function create(User $user): bool
    {
        return $user->is_admin || $user->groups()->exists();
    }

    public function update(User $user, Event $event): bool
    {
        return $user->is_admin || $this->isCurator($user) || $this->roleIn($user, $event) !== null;
    }

    public function publish(User $user, Event $event): bool
    {
        if ($user->is_admin || $this->isCurator($user)) {
            return true;
        }

        return in_array($this->roleIn($user, $event), ['publisher', 'admin'], true);
    }

    public function delete(User $user, Event $event): bool
    {
        return $user->is_admin || in_array($this->roleIn($user, $event), ['publisher', 'admin'], true);
    }

    /** The user's role in the event's group, or null if not a member. */
    private function roleIn(User $user, Event $event): ?string
    {
        return $user->groups()->where('groups.id', $event->group_id)->first()?->pivot->role;
    }

    private function isCurator(User $user): bool
    {
        return $user->groups()->wherePivot('role', 'curator')->exists();
    }
}
