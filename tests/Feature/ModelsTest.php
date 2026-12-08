<?php

/**
 * The attribute casts, relations and helpers of the App\Models classes.
 */

declare(strict_types=1);

// cspell:ignore passcal rrule rdates exdates waitlisted firstname lastname rdate

use App\Models\Event;
use App\Models\EventImage;
use App\Models\EventInstance;
use App\Models\EventType;
use App\Models\Group;
use App\Models\GroupUser;
use App\Models\Image;
use App\Models\LinkedCalendar;
use App\Models\Place;
use App\Models\Registration;
use App\Models\RegistrationArchive;
use App\Models\Tag;
use App\Models\User;
use App\Models\Widget;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

it('casts each attribute as the model declares', function (Model $model, array $casts): void {
    expect($model->getCasts())->toBe($casts);
})->with([
    [fn (): Event => new Event, [
        'id' => 'int', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_all_day' => 'bool', 'is_multi_day' => 'bool',
        'is_online' => 'bool', 'is_starred' => 'bool', 'is_canceled' => 'bool', 'has_registration' => 'bool',
        'has_wait_list' => 'bool', 'rrule_verified' => 'bool', 'rdates' => 'array', 'exdates' => 'array',
        'a11y_report' => 'array', 'registration_opens_at' => 'datetime', 'registration_closes_at' => 'datetime',
    ]],
    [fn (): EventInstance => new EventInstance, ['id' => 'int', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_canceled' => 'bool']],
    [fn (): EventType => new EventType, ['id' => 'int', 'is_starred' => 'bool']],
    [fn (): Group => new Group, ['id' => 'int', 'is_excluded' => 'bool']],
    [fn (): Image => new Image, ['id' => 'int', 'is_decorative' => 'bool']],
    [fn (): LinkedCalendar => new LinkedCalendar, ['id' => 'int', 'defaults' => 'array', 'sync_state' => 'array', 'last_refreshed_at' => 'datetime', 'is_active' => 'bool']],
    [fn (): Place => new Place, ['id' => 'int', 'latitude' => 'float', 'longitude' => 'float', 'is_preset' => 'bool', 'requires_reservation' => 'bool']],
    [fn (): RegistrationArchive => new RegistrationArchive, ['id' => 'int', 'is_cancelled' => 'bool', 'is_waitlisted' => 'bool', 'registered_at' => 'datetime']],
    [fn (): Tag => new Tag, ['id' => 'int', 'is_starred' => 'bool']],
    [fn (): User => new User, ['id' => 'int', 'email_verified_at' => 'datetime', 'password' => 'hashed', 'is_admin' => 'bool']],
    [fn (): Widget => new Widget, ['id' => 'int', 'args' => 'array']],
]);

it('reads the coordinates of a place as numbers, whatever the database returns for a decimal', function (): void {
    $place = new Place(['latitude' => '34.7000000', 'longitude' => '-92.3000000']);

    expect($place->latitude)->toBe(34.7)
        ->and($place->longitude)->toBe(-92.3)
        ->and((new Place)->latitude)->toBeNull();
});

it('lists the group roles and what each may do', function (): void {
    expect(Group::ROLES)->toBe([
        'editor' => "Editor \u{2014} create/edit events, cannot publish",
        'publisher' => "Publisher \u{2014} editor + publish (still a11y-gated)",
        'curator' => "Curator \u{2014} publisher across all groups they see",
        'admin' => "Admin \u{2014} full control of this group",
    ]);
});

it('lets a user be filled with its profile fields and hides the secrets', function (): void {
    $user = new User;

    expect($user->getFillable())->toBe(['name', 'username', 'email', 'password', 'is_admin', 'lw_id'])
        ->and($user->getHidden())->toBe(['password', 'remember_token']);
});

it('stores a password hashed', function (): void {
    $user = User::create(['name' => 'N', 'email' => 'n@test.test', 'password' => 'secret-pass']);

    $raw = $user->getRawOriginal('password');
    assert(is_string($raw));

    expect($raw)->not->toBe('secret-pass')
        ->and(Hash::check('secret-pass', $raw))->toBeTrue();
});

it('has no timestamps on an instance or an archived registration', function (): void {
    expect((new EventInstance)->usesTimestamps())->toBeFalse()
        ->and((new RegistrationArchive)->usesTimestamps())->toBeFalse()
        ->and((new Event)->usesTimestamps())->toBeTrue();
});

/** @return array{Group, Event} */
function modelFixture(): array
{
    $group = Group::create(['name' => 'G', 'slug' => 'g', 'timezone' => 'America/Chicago']);
    $event = Event::create([
        'group_id' => $group->id, 'title' => 'T', 'status' => 'published', 'visibility' => 'public',
        'starts_at' => '2027-03-12 18:00:00', 'timezone' => 'America/Chicago', 'recurrence' => 'none',
    ]);

    return [$group, $event];
}

it('relates an event to what it belongs to and what belongs to it', function (): void {
    [$group, $event] = modelFixture();
    $place = Place::create(['title' => 'Hall']);
    $event->update(['place_id' => $place->id]);
    $instance = $event->instances()->create(['starts_at' => '2027-03-12 18:00:00']);
    $tag = Tag::create(['title' => 'a']);
    $type = EventType::create(['dimension' => 'type', 'title' => 'Talk']);
    $event->tags()->attach($tag);
    $event->types()->attach($type);
    $registration = Registration::create(['event_id' => $event->id, 'firstname' => 'A', 'lastname' => 'B', 'email' => 'a@test.test', 'cancel_token' => 'tok']);

    expect($event->group->is($group))->toBeTrue()
        ->and(present($event->place)->is($place))->toBeTrue()
        ->and($event->instances->pluck('id')->all())->toBe([$instance->id])
        ->and($event->tags->pluck('id')->all())->toBe([$tag->id])
        ->and($event->types->pluck('id')->all())->toBe([$type->id])
        ->and($event->registrations->pluck('id')->all())->toBe([$registration->id])
        ->and($tag->events->pluck('id')->all())->toBe([$event->id])
        ->and($type->events->pluck('id')->all())->toBe([$event->id])
        ->and($place->events->pluck('id')->all())->toBe([$event->id])
        ->and($instance->event->is($event))->toBeTrue()
        ->and($registration->event->is($event))->toBeTrue();
});

it('orders the images of an event by position and exposes the position', function (): void {
    [, $event] = modelFixture();
    $second = Image::create(['filename' => 'b']);
    $first = Image::create(['filename' => 'a']);
    $event->images()->attach([$second->id => ['position' => 2], $first->id => ['position' => 1]]);

    expect($event->images->pluck('id')->all())->toBe([$first->id, $second->id])
        ->and($event->images->pluck('pivot.position')->all())->toBe([1, 2])
        ->and($event->images()->first()?->pivot)->toBeInstanceOf(EventImage::class)
        ->and($first->events->pluck('id')->all())->toBe([$event->id]);
});

it('relates a copy of an event to its origin and back', function (): void {
    [$group, $event] = modelFixture();
    $copy = Event::create([
        'group_id' => $group->id, 'title' => 'Copy', 'status' => 'published', 'visibility' => 'public',
        'starts_at' => '2027-03-12 18:00:00', 'timezone' => 'America/Chicago', 'recurrence' => 'none', 'origin_event_id' => $event->id,
    ]);

    expect(present($copy->origin)->is($event))->toBeTrue()
        ->and($event->linkedCopies->pluck('id')->all())->toBe([$copy->id])
        ->and($event->origin)->toBeNull();
});

it('knows whether an event repeats', function (string $recurrence, bool $repeats): void {
    expect(new Event(['recurrence' => $recurrence])->isRecurring())->toBe($repeats);
})->with([['none', false], ['rrule', true], ['rdate', true]]);

it('relates a group to its events, members and linked calendars, with the role of each member', function (): void {
    [$group, $event] = modelFixture();
    $user = User::create(['name' => 'U', 'email' => 'u@test.test', 'password' => 'x']);
    $group->users()->attach($user, ['role' => 'publisher']);
    $calendar = LinkedCalendar::create(['group_id' => $group->id, 'title' => 'Feed']);

    expect($group->events->pluck('id')->all())->toBe([$event->id])
        ->and($group->users->pluck('id')->all())->toBe([$user->id])
        ->and($group->users()->first()?->pivot->role)->toBe('publisher')
        ->and($user->groups()->first()?->pivot->role)->toBe('publisher')
        ->and($group->users()->first()?->pivot)->toBeInstanceOf(GroupUser::class)
        ->and($user->groups()->first()?->pivot)->toBeInstanceOf(GroupUser::class)
        ->and($group->linkedCalendars->pluck('id')->all())->toBe([$calendar->id])
        ->and($calendar->group->is($group))->toBeTrue();
});

it('relates images, tags and widgets to their group', function (): void {
    [$group] = modelFixture();
    $image = Image::create(['filename' => 'a', 'group_id' => $group->id]);
    $tag = Tag::create(['title' => 'a', 'group_id' => $group->id]);
    $widget = Widget::create(['title' => 'W', 'group_id' => $group->id]);

    expect(present($image->group)->is($group))->toBeTrue()
        ->and(present($tag->group)->is($group))->toBeTrue()
        ->and(present($widget->group)->is($group))->toBeTrue();
});

it('relates a registration to its instance and an archive to its event', function (): void {
    [, $event] = modelFixture();
    $instance = $event->instances()->create(['starts_at' => '2027-03-12 18:00:00']);
    $registration = Registration::create(['event_id' => $event->id, 'event_instance_id' => $instance->id, 'firstname' => 'A', 'lastname' => 'B', 'email' => 'a@test.test', 'cancel_token' => 'tok']);
    $archive = RegistrationArchive::create(['lw_id' => 1, 'lw_event_id' => 2, 'event_id' => $event->id]);

    expect(present($registration->instance)->is($instance))->toBeTrue()
        ->and(present($archive->event)->is($event))->toBeTrue();
});

it('names a registrant from first and last name', function (string $first, string $last, string $name): void {
    expect(new Registration(['firstname' => $first, 'lastname' => $last])->name())->toBe($name);
})->with([['Ann', 'Lee', 'Ann Lee'], ['Ann', '', 'Ann'], ['', 'Lee', 'Lee'], ['  Ann', 'Lee  ', 'Ann Lee']]);

it('is global when a tag has no group', function (): void {
    [$group] = modelFixture();

    expect(Tag::create(['title' => 'global'])->isGlobal())->toBeTrue()
        ->and(Tag::create(['title' => 'owned', 'group_id' => $group->id])->isGlobal())->toBeFalse();
});

it('lets an admin or a group member into the panel and nobody else', function (): void {
    [$group] = modelFixture();
    $panel = present(Filament::getPanel('admin'));
    $admin = User::create(['name' => 'A', 'email' => 'a@test.test', 'password' => 'x', 'is_admin' => true]);
    $member = User::create(['name' => 'M', 'email' => 'm@test.test', 'password' => 'x']);
    $member->groups()->attach($group, ['role' => 'editor']);
    $stranger = User::create(['name' => 'S', 'email' => 's@test.test', 'password' => 'x']);

    expect($admin->canAccessPanel($panel))->toBeTrue()
        ->and($member->canAccessPanel($panel))->toBeTrue()
        ->and($stranger->canAccessPanel($panel))->toBeFalse();
});

it('knows a curator and a member of a group', function (): void {
    [$group] = modelFixture();
    $other = Group::create(['name' => 'O', 'slug' => 'o', 'timezone' => 'UTC']);
    $curator = User::create(['name' => 'C', 'email' => 'c@test.test', 'password' => 'x']);
    $curator->groups()->attach($group, ['role' => 'curator']);
    $editor = User::create(['name' => 'E', 'email' => 'e@test.test', 'password' => 'x']);
    $editor->groups()->attach($group, ['role' => 'editor']);

    expect($curator->isCurator())->toBeTrue()
        ->and($editor->isCurator())->toBeFalse()
        ->and($editor->isMemberOf($group->id))->toBeTrue()
        ->and($editor->isMemberOf($other->id))->toBeFalse()
        ->and($editor->isMemberOf(null))->toBeFalse();
});
