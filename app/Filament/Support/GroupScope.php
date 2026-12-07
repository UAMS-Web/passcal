<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * Limits the group and event selectors of the admin forms to what the signed-in
 * user may write to, and checks the submitted value on the server, since a
 * selector's options are a convenience and the request can carry any id.
 */
final class GroupScope
{
    /** Restricts a groups query to the groups the user may write to. */
    public static function limitGroups(Builder $query): Builder
    {
        $ids = self::user()?->writableGroupIds();

        return $ids === null ? $query : $query->whereIn('groups.id', $ids);
    }

    /** Restricts an events query to the events in the groups the user may write to. */
    public static function limitEvents(Builder $query): Builder
    {
        $ids = self::user()?->writableGroupIds();

        return $ids === null ? $query : $query->whereIn('events.group_id', $ids);
    }

    /** The submitted group must be one the user may write to. */
    public static function groupRule(): mixed
    {
        $ids = self::user()?->writableGroupIds();

        return $ids === null ? 'nullable' : Rule::in($ids);
    }

    /** The submitted event must sit in a group the user may write to. */
    public static function eventRule(): mixed
    {
        $ids = self::user()?->writableGroupIds();

        return $ids === null ? 'nullable' : Rule::exists('events', 'id')->whereIn('group_id', $ids);
    }

    private static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
