<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Registration;
use App\Models\User;

/**
 * Registrations carry attendee names, email addresses and phone numbers.
 * Global admins (users.is_admin) and curators manage them for every event;
 * every other member manages only the registrations of events in their own
 * groups, whatever their role there, since RSVP handling is part of running
 * the event. RegistrationResource scopes its query the same way so the list
 * and the CSV export never show another group's attendees.
 *
 * Auto-discovered by Laravel (App\Models\Registration → App\Policies\
 * RegistrationPolicy), so Filament's RegistrationResource enforces it for
 * navigation, list, create, edit and delete without further wiring.
 */
class RegistrationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_admin || $user->groups()->exists();
    }

    public function view(User $user, Registration $registration): bool
    {
        return $this->canManage($user, $registration);
    }

    public function create(User $user): bool
    {
        return $user->is_admin || $user->groups()->exists();
    }

    public function update(User $user, Registration $registration): bool
    {
        return $this->canManage($user, $registration);
    }

    public function delete(User $user, Registration $registration): bool
    {
        return $this->canManage($user, $registration);
    }

    private function canManage(User $user, Registration $registration): bool
    {
        return $user->is_admin || $user->isCurator() || $user->isMemberOf(self::intOrNull(data_get($registration, 'event.group_id')));
    }

    /** The value when it is an integer, otherwise null: a record whose event is gone has no group. */
    private static function intOrNull(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }
}
