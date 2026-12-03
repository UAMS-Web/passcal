<?php

declare(strict_types=1);

use App\Filament\Resources\EventSuggestions\EventSuggestionResource;
use App\Filament\Resources\EventTypes\EventTypeResource;
use App\Filament\Resources\Groups\GroupResource;
use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Filament\Resources\Groups\RelationManagers\UsersRelationManager;
use App\Filament\Resources\Places\PlaceResource;
use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Tags\TagResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Widgets\WidgetResource;
use App\Models\Event;
use App\Models\EventSuggestion;
use App\Models\Group;
use App\Models\Registration;
use App\Models\Tag;
use App\Models\User;
use App\Models\Widget;
use Filament\Facades\Filament;
use Filament\Resources\Resource;

/**
 * Policies for the admin resources beyond events and linked calendars: users
 * and groups are elevated surfaces, registrations are scoped to the member's
 * own groups, and the lookup tables are readable by every member but managed
 * by admins and curators (or, for group-owned tags and widgets, the group).
 */
function resourceGroup(string $slug = 'g'): Group
{
    return Group::firstOrCreate(['slug' => $slug], ['name' => strtoupper($slug), 'timezone' => 'America/Chicago']);
}

function resourceMember(string $role, ?Group $group = null): User
{
    $user = User::create([
        'name' => "u-{$role}", 'email' => "{$role}@test.test", 'password' => 'x',
    ]);
    $user->groups()->attach($group ?? resourceGroup(), ['role' => $role]);

    return $user;
}

function resourceAdmin(): User
{
    return User::create([
        'name' => 'admin', 'email' => 'admin@test.test', 'password' => 'x', 'is_admin' => true,
    ]);
}

function resourceEvent(Group $group): Event
{
    return Event::create([
        'group_id' => $group->id, 'title' => "E-{$group->slug}", 'status' => 'published',
        'visibility' => 'public', 'starts_at' => now()->addDay(),
        'timezone' => 'America/Chicago', 'recurrence' => 'none', 'has_registration' => true,
    ]);
}

function resourceRegistration(Group $group): Registration
{
    return Registration::create([
        'event_id' => resourceEvent($group)->id, 'firstname' => 'A', 'lastname' => 'B',
        'email' => "a@{$group->slug}.test", 'cancel_token' => "t-{$group->slug}",
    ]);
}

/**
 * Filament registers a resource's navigation item only when the resource is
 * both flagged for navigation and accessible to the signed-in user, and it
 * caches the built menu per process, so the two checks are read directly.
 *
 * @param  class-string<resource>  $resource
 */
function resourceInNavigation(string $resource, User $user): bool
{
    test()->flushSession();
    test()->actingAs($user);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    return $resource::shouldRegisterNavigation() && $resource::canAccess();
}

// Users and groups

it('returns 403 to editors and publishers on the user and group pages', function (): void {
    $admin = resourceAdmin();

    foreach (['editor', 'publisher'] as $role) {
        $user = resourceMember($role);
        expect($user->can('update', $admin))->toBeFalse()
            ->and($user->can('update', resourceGroup()))->toBeFalse();

        $this->flushSession();
        $this->actingAs($user);
        $this->get(UserResource::getUrl('index'))->assertForbidden();
        $this->get(UserResource::getUrl('edit', ['record' => $admin]))->assertForbidden();
        $this->get(GroupResource::getUrl('index'))->assertForbidden();
        $this->get(GroupResource::getUrl('create'))->assertForbidden();
        $this->get(GroupResource::getUrl('edit', ['record' => resourceGroup()]))->assertForbidden();
    }
});

it('lets an admin reach the user and group pages', function (): void {
    $this->actingAs(resourceAdmin());
    $this->get(UserResource::getUrl('index'))->assertOk();
    $this->get(UserResource::getUrl('create'))->assertOk();
    $this->get(GroupResource::getUrl('index'))->assertOk();
    $this->get(GroupResource::getUrl('create'))->assertOk();
    $this->get(GroupResource::getUrl('edit', ['record' => resourceGroup()]))->assertOk();
});

it('lets a curator edit groups but not create them or manage users', function (): void {
    $this->actingAs(resourceMember('curator'));
    $this->get(GroupResource::getUrl('edit', ['record' => resourceGroup()]))->assertOk();
    $this->get(GroupResource::getUrl('create'))->assertForbidden();
    $this->get(UserResource::getUrl('index'))->assertForbidden();
});

// Registrations

it('shows an editor only their own groups registrations', function (): void {
    $own = resourceRegistration(resourceGroup());
    $foreign = resourceRegistration(resourceGroup('other'));
    $editor = resourceMember('editor');

    expect($editor->can('view', $own))->toBeTrue()
        ->and($editor->can('view', $foreign))->toBeFalse()
        ->and($editor->can('update', $foreign))->toBeFalse();

    $this->actingAs($editor);

    expect(RegistrationResource::getEloquentQuery()->pluck('id')->all())->toBe([$own->id]);

    $this->get(RegistrationResource::getUrl('edit', ['record' => $own]))->assertOk();
    // The foreign row is outside the scoped query, so the page cannot resolve it.
    $this->get(RegistrationResource::getUrl('edit', ['record' => $foreign]))->assertNotFound();
});

it('shows admins and curators every groups registrations', function (): void {
    $own = resourceRegistration(resourceGroup());
    $foreign = resourceRegistration(resourceGroup('other'));

    foreach ([resourceAdmin(), resourceMember('curator')] as $user) {
        expect($user->can('update', $foreign))->toBeTrue();

        $this->flushSession();
        $this->actingAs($user);

        expect(RegistrationResource::getEloquentQuery()->pluck('id')->all())
            ->toEqualCanonicalizing([$own->id, $foreign->id]);

        $this->get(RegistrationResource::getUrl('edit', ['record' => $foreign]))->assertOk();
    }
});

// Lookup tables and suggestions

it('lets an editor read the lookup tables but not manage them', function (): void {
    $this->actingAs(resourceMember('editor'));

    foreach ([EventSuggestionResource::class, EventTypeResource::class, PlaceResource::class, TagResource::class, WidgetResource::class] as $resource) {
        $this->get($resource::getUrl('index'))->assertOk();
    }

    foreach ([EventSuggestionResource::class, EventTypeResource::class, PlaceResource::class] as $resource) {
        $this->get($resource::getUrl('create'))->assertForbidden();
    }
});

it('lets an editor manage only their own groups tags and widgets', function (): void {
    $other = resourceGroup('other');
    $ownTag = Tag::create(['title' => 'Own', 'group_id' => resourceGroup()->id]);
    $globalTag = Tag::create(['title' => 'Global']);
    $ownWidget = Widget::create(['title' => 'Own', 'group_id' => resourceGroup()->id]);
    $foreignWidget = Widget::create(['title' => 'Foreign', 'group_id' => $other->id]);

    $this->actingAs(resourceMember('editor'));
    $this->get(TagResource::getUrl('create'))->assertOk();
    $this->get(TagResource::getUrl('edit', ['record' => $ownTag]))->assertOk();
    $this->get(TagResource::getUrl('edit', ['record' => $globalTag]))->assertForbidden();
    $this->get(WidgetResource::getUrl('create'))->assertOk();
    $this->get(WidgetResource::getUrl('edit', ['record' => $ownWidget]))->assertOk();
    $this->get(WidgetResource::getUrl('edit', ['record' => $foreignWidget]))->assertForbidden();
});

it('shows an editor only suggestions involving their own groups', function (): void {
    $other = resourceGroup('other');
    $third = resourceGroup('third');
    $sent = EventSuggestion::create(['event_id' => resourceEvent(resourceGroup())->id, 'to_group_id' => $other->id]);
    $received = EventSuggestion::create(['event_id' => resourceEvent($other)->id, 'to_group_id' => resourceGroup()->id]);
    $unrelated = EventSuggestion::create(['event_id' => resourceEvent($third)->id, 'to_group_id' => $other->id]);
    $editor = resourceMember('editor');

    expect($editor->can('view', $received))->toBeTrue()
        ->and($editor->can('view', $unrelated))->toBeFalse();

    $this->actingAs($editor);

    expect(EventSuggestionResource::getEloquentQuery()->pluck('id')->all())
        ->toEqualCanonicalizing([$sent->id, $received->id]);
});

it('lets admins and curators manage the lookup tables', function (): void {
    $globalTag = Tag::create(['title' => 'Global']);

    foreach ([resourceAdmin(), resourceMember('curator')] as $user) {
        $this->flushSession();
        $this->actingAs($user);

        foreach ([EventSuggestionResource::class, EventTypeResource::class, PlaceResource::class, TagResource::class, WidgetResource::class] as $resource) {
            $this->get($resource::getUrl('create'))->assertOk();
        }

        $this->get(TagResource::getUrl('edit', ['record' => $globalTag]))->assertOk();
    }
});

// Navigation, create buttons and the members panel

it('hides users and groups from editors in the navigation and shows groups to curators', function (): void {
    foreach (['editor', 'publisher'] as $role) {
        $user = resourceMember($role);

        expect(resourceInNavigation(UserResource::class, $user))->toBeFalse()
            ->and(resourceInNavigation(GroupResource::class, $user))->toBeFalse();

        $user->delete();
    }

    $curator = resourceMember('curator');

    expect(resourceInNavigation(GroupResource::class, $curator))->toBeTrue()
        ->and(resourceInNavigation(UserResource::class, $curator))->toBeFalse();

    $admin = resourceAdmin();

    expect(resourceInNavigation(UserResource::class, $admin))->toBeTrue()
        ->and(resourceInNavigation(GroupResource::class, $admin))->toBeTrue();
});

it('gives an editor no create button on places and event types', function (): void {
    $this->actingAs(resourceMember('editor'));
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    expect(PlaceResource::canViewAny())->toBeTrue()
        ->and(PlaceResource::canCreate())->toBeFalse()
        ->and(EventTypeResource::canViewAny())->toBeTrue()
        ->and(EventTypeResource::canCreate())->toBeFalse();

    $this->get(PlaceResource::getUrl('index'))->assertOk()->assertDontSee('New place');
    $this->get(EventTypeResource::getUrl('index'))->assertOk()->assertDontSee('New event type');
});

it('makes the members panel reachable by curators and admins only', function (): void {
    $group = resourceGroup();
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    foreach ([['curator', true], ['editor', false], ['publisher', false]] as [$role, $expected]) {
        $this->flushSession();
        $this->actingAs(resourceMember($role));

        expect(UsersRelationManager::canViewForRecord($group, EditGroup::class))->toBe($expected);

        User::query()->where('email', "{$role}@test.test")->delete();
    }

    $this->flushSession();
    $this->actingAs(resourceAdmin());

    expect(UsersRelationManager::canViewForRecord($group, EditGroup::class))->toBeTrue();
});
