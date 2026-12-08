<?php

/**
 * What a group member may submit from the admin forms: App\Filament\Support\GroupScope and the status rule.
 */

declare(strict_types=1);

// cspell:ignore firstname lastname

use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Registrations\RegistrationResource;
use App\Filament\Resources\Tags\TagResource;
use App\Filament\Resources\Widgets\WidgetResource;
use App\Filament\Support\GroupScope;
use App\Models\Event;
use App\Models\Group;
use App\Models\Registration;
use App\Models\Tag;
use App\Models\User;
use App\Models\Widget;
use Filament\Forms\Components\Select;
use Illuminate\Auth\GenericUser;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function scopeGroup(string $slug): Group
{
    return Group::firstOrCreate(['slug' => $slug], ['name' => $slug, 'timezone' => 'America/Chicago']);
}

function scopeUser(string $role): User
{
    $user = User::create(['name' => $role, 'email' => "{$role}@scope.test", 'password' => 'x']);
    scopeGroup('own')->users()->attach($user, ['role' => $role]);
    scopeGroup('other');

    return $user;
}

/** @param  array<string, mixed>  $attributes */
function scopeEvent(string $group, array $attributes = []): Event
{
    return Event::create(array_merge([
        'title' => 'Seminar', 'group_id' => scopeGroup($group)->id, 'status' => 'draft', 'visibility' => 'public',
        'timezone' => 'America/Chicago', 'starts_at' => '2027-03-05 12:00:00',
    ], $attributes));
}

/** @return array<string, mixed> */
function scopeEventData(string $group, string $status): array
{
    return [
        'title' => 'Seminar', 'group_id' => scopeGroup($group)->id, 'starts_at' => '2027-03-05 12:00:00',
        'status' => $status, 'visibility' => 'public', 'timezone' => 'America/Chicago',
    ];
}

/** @return Testable<Component> */
function scopePage(string $resource, string $page, ?int $record = null): Testable
{
    /** @var class-string<Filament\Resources\Resource> $resource */
    return Livewire::test($resource::getPages()[$page]->getPage(), $record === null ? [] : ['record' => $record]);
}

beforeEach(function (): void {
    $this->travelTo('2027-03-01 12:00:00');
});

it('does not let an editor create an event in another group', function (): void {
    $this->actingAs(scopeUser('editor'));

    scopePage(EventResource::class, 'create')
        ->fillForm(scopeEventData('other', 'draft'))
        ->call('create')
        ->assertHasFormErrors(['group_id']);

    expect(Event::count())->toBe(0);
});

it('does not let an editor move an event into another group', function (): void {
    $this->actingAs(scopeUser('editor'));
    $event = scopeEvent('own');

    scopePage(EventResource::class, 'edit', $event->id)
        ->fillForm(['group_id' => scopeGroup('other')->id])
        ->call('save')
        ->assertHasFormErrors(['group_id']);

    expect(stored($event)->group_id)->toBe(scopeGroup('own')->id);
});

it('does not let an editor publish from the create or edit form', function (): void {
    $this->actingAs(scopeUser('editor'));

    scopePage(EventResource::class, 'create')
        ->fillForm(scopeEventData('own', 'published'))
        ->call('create')
        ->assertHasFormErrors(['status']);

    $draft = scopeEvent('own');
    scopePage(EventResource::class, 'edit', $draft->id)
        ->fillForm(['status' => 'published'])
        ->call('save')
        ->assertHasFormErrors(['status']);

    expect(Event::count())->toBe(1)
        ->and(stored($draft)->status)->toBe('draft');
});

it('offers an editor no published status and a publisher one', function (): void {
    $this->actingAs(scopeUser('editor'));
    $own = scopeGroup('own')->id;
    $options = fn (): array => array_keys(narrowTo(schemaOf(
        scopePage(EventResource::class, 'create')
            ->fillForm(['group_id' => $own])
    )->getFlatFields()['status'], Select::class)->getOptions());

    expect($options())->toBe(['draft', 'pending', 'hidden']);

    $this->actingAs(scopeUser('publisher'));
    expect($options())->toBe(['draft', 'pending', 'published', 'hidden']);
});

it('lets a publisher publish in their own group but not in another', function (): void {
    $this->actingAs(scopeUser('publisher'));

    scopePage(EventResource::class, 'create')
        ->fillForm(scopeEventData('own', 'published'))
        ->call('create')
        ->assertHasNoFormErrors();

    scopePage(EventResource::class, 'create')
        ->fillForm(scopeEventData('other', 'published'))
        ->call('create')
        ->assertHasFormErrors(['group_id']);
});

it('lets an editor keep an event that is already published when saving other changes', function (): void {
    $this->actingAs(scopeUser('editor'));
    $event = scopeEvent('own', ['status' => 'published']);

    scopePage(EventResource::class, 'edit', $event->id)
        ->fillForm(['title' => 'Renamed'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(stored($event)->title)->toBe('Renamed');
});

it('lists only the groups a member may write to, and every group for an administrator', function (): void {
    $groups = fn (): array => array_values(narrowTo(schemaOf(
        scopePage(EventResource::class, 'create')
    )->getFlatFields()['group_id'], Select::class)->getSearchResults(''));

    $this->actingAs(scopeUser('editor'));
    expect($groups())->toBe(['own']);

    $this->actingAs(User::create(['name' => 'admin', 'email' => 'admin@scope.test', 'password' => 'x', 'is_admin' => true]));
    expect($groups())->toBe(['other', 'own']);
});

it('does not let an editor create a widget owned by another group', function (): void {
    $this->actingAs(scopeUser('editor'));

    scopePage(WidgetResource::class, 'create')
        ->fillForm(['title' => 'W', 'group_id' => scopeGroup('other')->id])
        ->call('create')
        ->assertHasFormErrors(['group_id']);

    expect(Widget::count())->toBe(0);
});

it('does not let an editor create a tag in another group or a global tag', function (): void {
    $this->actingAs(scopeUser('editor'));

    scopePage(TagResource::class, 'create')
        ->fillForm(['title' => 'T', 'group_id' => scopeGroup('other')->id, 'is_starred' => true])
        ->call('create')
        ->assertHasFormErrors(['group_id']);

    scopePage(TagResource::class, 'create')
        ->fillForm(['title' => 'T', 'group_id' => null, 'is_starred' => true])
        ->call('create')
        ->assertHasFormErrors(['group_id' => 'required']);

    expect(Tag::count())->toBe(0);
});

it('lets an administrator create a global tag', function (): void {
    $this->actingAs(User::create(['name' => 'admin', 'email' => 'admin@scope.test', 'password' => 'x', 'is_admin' => true]));

    scopePage(TagResource::class, 'create')
        ->fillForm(['title' => 'T', 'group_id' => null, 'is_starred' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Tag::where('title', 'T')->sole()->group_id)->toBeNull();
});

it('does not let an editor move a registration onto another groups event', function (): void {
    $this->actingAs(scopeUser('editor'));
    $own = scopeEvent('own');
    $other = scopeEvent('other', ['title' => 'Elsewhere']);
    $registration = Registration::create([
        'event_id' => $own->id, 'firstname' => 'A', 'lastname' => 'B', 'email' => 'a@b.test', 'attending' => 1, 'status' => 'confirmed',
        'cancel_token' => 'scope-token',
    ]);

    scopePage(RegistrationResource::class, 'edit', $registration->id)
        ->fillForm(['event_id' => $other->id])
        ->call('save')
        ->assertHasFormErrors(['event_id']);

    expect(stored($registration)->event_id)->toBe($own->id);

    $choices = narrowTo(schemaOf(
        scopePage(RegistrationResource::class, 'edit', $registration->id)
    )->getFlatFields()['event_id'], Select::class)->getSearchResults('');

    expect(array_values($choices))->toBe(['Seminar']);
});

it('says why an editor may not publish, and still lets an editor save a draft', function (): void {
    $this->actingAs(scopeUser('editor'));

    $page = scopePage(EventResource::class, 'create')
        ->fillForm(scopeEventData('own', 'published'))
        ->call('create')
        ->assertHasFormErrors(['status']);

    /** @var MessageBag $errors */
    $errors = $page->errors();
    expect($errors->get('data.status'))->toContain('You may not publish events in this group.');

    scopePage(EventResource::class, 'create')
        ->fillForm(scopeEventData('own', 'draft'))
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Event::where('status', 'draft')->count())->toBe(1);
});

it('applies no group limit when nobody is signed in or the signed-in user is not an application user', function (): void {
    scopeUser('editor');
    $groups = Group::count();
    $events = scopeEvent('other');
    $limitedGroups = fn (): int => GroupScope::limitGroups(Group::query())->count();
    $limitedEvents = fn (): int => GroupScope::limitEvents(Event::query())->count();

    foreach ([null, new GenericUser(['id' => 1])] as $who) {
        $who instanceof GenericUser ? $this->actingAs($who) : auth()->logout();

        expect($limitedGroups())->toBe($groups)
            ->and($limitedEvents())->toBe(1)
            ->and(GroupScope::groupRule())->toBe('nullable')
            ->and(GroupScope::eventRule())->toBe('nullable');
    }

    expect($events->exists)->toBeTrue();
});

it('checks a submitted group and event against the groups the user may write to', function (): void {
    $editor = scopeUser('editor');
    $own = scopeEvent('own');
    $other = scopeEvent('other');
    $passes = fn (string $rule, array $value): bool => Validator::make(['v' => $value[0]], ['v' => [GroupScope::{$rule}()]])->passes();

    $this->actingAs($editor);
    expect($passes('groupRule', [scopeGroup('own')->id]))->toBeTrue()
        ->and($passes('groupRule', [scopeGroup('other')->id]))->toBeFalse()
        ->and($passes('eventRule', [$own->id]))->toBeTrue()
        ->and($passes('eventRule', [$other->id]))->toBeFalse();

    $this->actingAs(User::create(['name' => 'admin', 'email' => 'admin@scope.test', 'password' => 'x', 'is_admin' => true]));
    expect($passes('groupRule', [scopeGroup('other')->id]))->toBeTrue()
        ->and($passes('eventRule', [$other->id]))->toBeTrue();
});
