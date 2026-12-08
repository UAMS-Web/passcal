<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventSuggestion;
use App\Models\EventType;
use App\Models\Group;
use App\Models\Place;
use App\Models\Registration;
use App\Models\Tag;
use App\Models\User;
use App\Models\Widget;
use App\Policies\EventPolicy;
use App\Policies\EventSuggestionPolicy;
use App\Policies\EventTypePolicy;
use App\Policies\GroupPolicy;
use App\Policies\PlacePolicy;
use App\Policies\RegistrationPolicy;
use App\Policies\TagPolicy;
use App\Policies\UserPolicy;
use App\Policies\WidgetPolicy;

/**
 * Which role passes each policy check under App\Policies, asked of the policy
 * classes directly.
 */
function policyGroup(string $slug = 'g'): Group
{
    return Group::firstOrCreate(['slug' => $slug], ['name' => $slug, 'timezone' => 'America/Chicago']);
}

/** `admin` is a global admin with no group; `outsider` has no group either. */
function policyUser(string $kind): User
{
    $user = User::create([
        'name' => $kind, 'email' => "{$kind}@test.test", 'password' => 'x', 'is_admin' => $kind === 'admin',
    ]);
    if (! in_array($kind, ['admin', 'outsider'], true)) {
        // A curator's role sits in another group; the rest are held in the event's group.
        $user->groups()->attach(
            policyGroup($kind === 'curator' ? 'elsewhere' : 'g'),
            ['role' => $kind === 'groupadmin' ? 'admin' : $kind],
        );
    }

    return $user;
}

function policyEvent(): Event
{
    return Event::create([
        'group_id' => policyGroup()->id, 'title' => 'E', 'starts_at' => '2027-01-05 18:00:00',
        'timezone' => 'America/Chicago',
    ]);
}

it('lets a global admin with no group list and create', function (string $policy, string $ability): void {
    expect((new $policy)->{$ability}(policyUser('admin')))->toBeTrue()
        ->and((new $policy)->{$ability}(policyUser('outsider')))->toBeFalse();
})->with([
    [EventPolicy::class, 'viewAny'],
    [EventPolicy::class, 'create'],
    [EventTypePolicy::class, 'viewAny'],
    [PlacePolicy::class, 'viewAny'],
    [EventTypePolicy::class, 'create'],
    [RegistrationPolicy::class, 'viewAny'],
    [RegistrationPolicy::class, 'create'],
    [TagPolicy::class, 'viewAny'],
    [TagPolicy::class, 'create'],
    [WidgetPolicy::class, 'viewAny'],
    [WidgetPolicy::class, 'create'],
]);

it('lets a global admin view records with no group', function (Closure $view): void {
    expect($view(policyUser('admin')))->toBeTrue();
})->with([
    'event types' => [fn (User $admin): bool => (new EventTypePolicy)->view($admin, new EventType)],
    'places' => [fn (User $admin): bool => (new PlacePolicy)->view($admin, new Place)],
    'tags' => [fn (User $admin): bool => (new TagPolicy)->view($admin, new Tag)],
    'widgets' => [fn (User $admin): bool => (new WidgetPolicy)->view($admin, new Widget)],
]);

it('lets an admin or a curator delete in bulk and manage what has no group', function (string $kind): void {
    $user = policyUser($kind);

    expect((new TagPolicy)->deleteAny($user))->toBeTrue()
        ->and((new WidgetPolicy)->deleteAny($user))->toBeTrue()
        ->and((new TagPolicy)->update($user, new Tag))->toBeTrue()
        ->and((new WidgetPolicy)->update($user, new Widget))->toBeTrue();
})->with(['admin', 'curator']);

it('decides what each role may do to an event', function (string $kind, array $allowed): void {
    $user = policyUser($kind);
    $event = policyEvent();
    $policy = new EventPolicy;

    expect(array_values(array_filter(
        ['view', 'update', 'publish', 'delete'],
        fn (string $ability): bool => $policy->{$ability}($user, $event),
    )))->toBe($allowed);
})->with([
    ['admin', ['view', 'update', 'publish', 'delete']],
    ['curator', ['view', 'update', 'publish']],
    ['editor', ['view', 'update']],
    ['publisher', ['view', 'update', 'publish', 'delete']],
    ['groupadmin', ['view', 'update', 'publish', 'delete']],
    ['outsider', []],
]);

it('refuses a record whose event is gone instead of failing', function (): void {
    $outsider = policyUser('outsider');

    expect((new EventSuggestionPolicy)->view($outsider, new EventSuggestion))->toBeFalse()
        ->and((new RegistrationPolicy)->view($outsider, new Registration))->toBeFalse();
});

it('lets a member of the group an event belongs to view a suggestion made from it', function (): void {
    $suggestion = EventSuggestion::create(['event_id' => policyEvent()->id, 'to_group_id' => policyGroup('target')->id]);
    $policy = new EventSuggestionPolicy;

    expect($policy->view(policyUser('editor'), $suggestion))->toBeTrue()
        ->and($policy->view(policyUser('outsider'), $suggestion))->toBeFalse();
});

it('answers no for a user with no admin flag', function (string $policy, string $ability, ?string $model): void {
    $arguments = $model === null ? [new User] : [new User, new $model];

    expect((new $policy)->{$ability}(...$arguments))->toBeFalse();
})->with([
    [UserPolicy::class, 'viewAny', null],
    [UserPolicy::class, 'view', User::class],
    [UserPolicy::class, 'create', null],
    [UserPolicy::class, 'update', User::class],
    [UserPolicy::class, 'delete', User::class],
    [UserPolicy::class, 'deleteAny', null],
    [GroupPolicy::class, 'create', null],
    [GroupPolicy::class, 'delete', Group::class],
    [GroupPolicy::class, 'deleteAny', null],
]);
