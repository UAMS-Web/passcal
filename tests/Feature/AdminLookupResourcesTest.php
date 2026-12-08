<?php

/**
 * The admin screens for event types, places, tags, users and groups: what each
 * list shows, what each form asks for, and which actions are offered.
 */

declare(strict_types=1);

// cspell:ignore passcal

use App\Filament\Resources\EventTypes\EventTypeResource;
use App\Filament\Resources\Groups\GroupResource;
use App\Filament\Resources\Places\PlaceResource;
use App\Filament\Resources\Tags\TagResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\EventType;
use App\Models\Group;
use App\Models\Place;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Livewire\Livewire;

beforeEach(function (): void {
    actingAsPanelAdmin();
});

it('offers list, create and edit screens for each lookup record', function (string $resource, Closure $record, array $columns, array $fields): void {
    /** @var class-string<Filament\Resources\Resource> $resource */
    /** @var Closure(): Model $record */
    expect(array_keys($resource::getPages()))->toBe(['index', 'create', 'edit']);

    $list = Livewire::test($resource::getPages()['index']->getPage());

    expect(tableShape(tableOf($list)))->toBe([
        'columns' => $columns,
        'filters' => [],
        'record' => ['EditAction'],
        'toolbar' => ['BulkActionGroup' => ['DeleteBulkAction']],
    ])->and(actionNames(headerActionsOf($list)))->toBe(['CreateAction']);

    $create = Livewire::test($resource::getPages()['create']->getPage());

    expect(formShape(schemaOf($create)))->toBe($fields);

    $edit = Livewire::test($resource::getPages()['edit']->getPage(), ['record' => $record()->getKey()]);

    expect(actionNames(headerActionsOf($edit)))->toBe(['DeleteAction']);
})->with([
    'event types' => [
        EventTypeResource::class,
        fn (): EventType => EventType::create(['dimension' => 'type', 'title' => 'Lecture']),
        [
            'dimension' => 'Dimension: search',
            'title' => 'Title: search',
            'is_starred' => 'Is starred: boolean',
            'lw_id' => 'Lw id: sort numeric',
            'created_at' => 'Created at: sort toggle hidden datetime',
            'updated_at' => 'Updated at: sort toggle hidden datetime',
        ],
        [
            'dimension' => "TextInput Dimension: required default='type'",
            'title' => 'TextInput Title: required',
            'is_starred' => 'Toggle Is starred: required default=false',
            'lw_id' => 'TextInput Lw id: numeric',
        ],
    ],
    'places' => [
        PlaceResource::class,
        fn (): Place => Place::create(['title' => 'Hall']),
        [
            'title' => 'Title: search',
            'latitude' => 'Latitude: sort numeric',
            'longitude' => 'Longitude: sort numeric',
            'is_preset' => 'Is preset: boolean',
            'requires_reservation' => 'Requires reservation: boolean',
            'reservation_instructions' => 'Reservation instructions: search',
            'lw_id' => 'Lw id: sort numeric',
            'created_at' => 'Created at: sort toggle hidden datetime',
            'updated_at' => 'Updated at: sort toggle hidden datetime',
        ],
        [
            'title' => 'TextInput Title: required',
            'latitude' => 'TextInput Latitude: numeric',
            'longitude' => 'TextInput Longitude: numeric',
            'is_preset' => 'Toggle Is preset: required default=false',
            'requires_reservation' => 'Toggle Requires reservation: required default=false',
            'reservation_instructions' => 'TextInput Reservation instructions:',
            'lw_id' => 'TextInput Lw id: numeric',
        ],
    ],
    'tags' => [
        TagResource::class,
        fn (): Tag => Tag::create(['title' => 'Research']),
        [
            'title' => 'Title: search',
            'group.name' => 'Group: search',
            'is_starred' => 'Is starred: boolean',
            'lw_id' => 'Lw id: sort numeric',
            'created_at' => 'Created at: sort toggle hidden datetime',
            'updated_at' => 'Updated at: sort toggle hidden datetime',
        ],
        [
            'title' => 'TextInput Title: required',
            'group_id' => 'Select Group:',
            'is_starred' => 'Toggle Is starred: required default=false',
            'lw_id' => 'TextInput Lw id: numeric',
        ],
    ],
    'users' => [
        UserResource::class,
        fn (): User => User::create(['name' => 'N', 'email' => 'n@test.test', 'password' => 'x']),
        [
            'name' => 'Name: search',
            'username' => 'Username: search',
            'email' => 'Email address: search',
            'email_verified_at' => 'Email verified at: sort datetime',
            'is_admin' => 'Is admin: boolean',
            'created_at' => 'Created at: sort toggle hidden datetime',
            'updated_at' => 'Updated at: sort toggle hidden datetime',
            'lw_id' => 'Lw id: sort numeric',
        ],
        [
            'name' => 'TextInput Name: required',
            'username' => 'TextInput Username:',
            'email' => 'TextInput Email address: required email',
            'email_verified_at' => 'DateTimePicker Email verified at:',
            'password' => 'TextInput Password: required password',
            'is_admin' => 'Toggle Is admin: required default=false',
            'lw_id' => 'TextInput Lw id: numeric',
        ],
    ],
    'groups' => [
        GroupResource::class,
        fn (): Group => Group::create(['name' => 'G', 'slug' => 'g', 'timezone' => 'America/Chicago']),
        [
            'name' => 'Name: search',
            'public_name' => 'Public name: search',
            'slug' => 'Slug: search',
            'timezone' => 'Timezone: search',
            'is_excluded' => 'Is excluded: boolean',
            'lw_id' => 'Lw id: sort numeric',
            'created_at' => 'Created at: sort toggle hidden datetime',
            'updated_at' => 'Updated at: sort toggle hidden datetime',
        ],
        [
            'name' => 'TextInput Name: required',
            'public_name' => 'TextInput Public name:',
            'slug' => 'TextInput Slug: required',
            'timezone' => "TextInput Timezone: required default='America/Chicago'",
            'is_excluded' => 'Toggle Is excluded: required default=false',
            'lw_id' => 'TextInput Lw id: numeric',
        ],
    ],
]);
