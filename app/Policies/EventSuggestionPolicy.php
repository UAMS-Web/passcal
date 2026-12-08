<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EventSuggestion;
use App\Models\User;

/**
 * Suggestions are made from the Events table ("Suggest to group", through
 * SharingService) and resolved by the receiving group's publishers with the
 * accept / decline table actions, which check EventPolicy::publish. The
 * resource's own create and edit forms write the rows directly, bypassing
 * SharingService, so they are reserved for global admins (users.is_admin) and
 * curators. Any member can list suggestions; EventSuggestionResource scopes
 * the list to suggestions sent from or to the member's own groups.
 *
 * Auto-discovered by Laravel (App\Models\EventSuggestion → App\Policies\
 * EventSuggestionPolicy), so Filament's EventSuggestionResource enforces it
 * for navigation, list, create, edit and delete without further wiring.
 */
class EventSuggestionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_admin || $user->groups()->exists();
    }

    public function view(User $user, EventSuggestion $suggestion): bool
    {
        return $this->canManage($user)
            || $user->isMemberOf($suggestion->to_group_id)
            || $user->isMemberOf(self::intOrNull(data_get($suggestion, 'event.group_id')));
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(User $user, EventSuggestion $suggestion): bool
    {
        return $this->canManage($user);
    }

    public function delete(User $user, EventSuggestion $suggestion): bool
    {
        return $this->canManage($user);
    }

    /** The value when it is an integer, otherwise null: a record whose event is gone has no group. */
    private static function intOrNull(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }

    private function canManage(User $user): bool
    {
        return $user->is_admin || $user->isCurator();
    }
}
