<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\LinkedCalendar;
use App\Models\User;

/**
 * Linked-calendar management is an elevated function: it controls automated
 * ingestion of external events into a group's calendar. Restricted to global
 * admins (users.is_admin) and curators (a curator role in any group). Editors
 * and publishers manage individual events, not feeds.
 *
 * Auto-discovered by Laravel (App\Models\LinkedCalendar → App\Policies\
 * LinkedCalendarPolicy), so Filament's LinkedCalendarResource enforces it for
 * navigation, list, create, edit and delete without further wiring.
 */
class LinkedCalendarPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->canManage($user);
    }

    public function view(User $user, LinkedCalendar $calendar): bool
    {
        return $this->canManage($user);
    }

    public function create(User $user): bool
    {
        return $this->canManage($user);
    }

    public function update(User $user, LinkedCalendar $calendar): bool
    {
        return $this->canManage($user);
    }

    public function delete(User $user, LinkedCalendar $calendar): bool
    {
        return $this->canManage($user);
    }

    private function canManage(User $user): bool
    {
        return $user->is_admin || $user->isCurator();
    }
}
