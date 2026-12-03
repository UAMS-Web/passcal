<?php

declare(strict_types=1);

use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Filament\Resources\Groups\RelationManagers\UsersRelationManager;
use App\Models\Group;
use App\Models\LinkedCalendar;
use App\Models\User;

/**
 * The membership panel and the linked-calendar resource are elevated admin
 * surfaces: only global admins (is_admin) and curators may manage them.
 */
function adminAuthGroup(): Group
{
    return Group::firstOrCreate(['slug' => 'g'], ['name' => 'G', 'timezone' => 'America/Chicago']);
}

/**
 * A global admin for 'admin', otherwise a member of the group with that role.
 */
function adminAuthUser(string $role): User
{
    if ($role === 'admin') {
        return User::create([
            'name' => 'admin', 'email' => 'admin@test.test', 'password' => 'x', 'is_admin' => true,
        ]);
    }

    $user = User::create([
        'name' => "u-{$role}", 'email' => "{$role}@test.test", 'password' => 'x',
    ]);
    $user->groups()->attach(adminAuthGroup(), ['role' => $role]);

    return $user;
}

// Linked-calendar resource policy

it('lets admins and curators manage linked calendars', function (string $role): void {
    $user = adminAuthUser($role);

    expect($user->can('viewAny', LinkedCalendar::class))->toBeTrue()
        ->and($user->can('create', LinkedCalendar::class))->toBeTrue();
})->with(['admin', 'curator']);

it('keeps editors and publishers from managing linked calendars', function (string $role): void {
    $user = adminAuthUser($role);

    expect($user->can('viewAny', LinkedCalendar::class))->toBeFalse()
        ->and($user->can('create', LinkedCalendar::class))->toBeFalse();
})->with(['editor', 'publisher']);

// Members relation manager visibility

it('shows the members panel to admins and curators', function (string $role): void {
    $group = adminAuthGroup();

    $this->actingAs(adminAuthUser($role));

    expect(UsersRelationManager::canViewForRecord($group, EditGroup::class))->toBeTrue();
})->with(['admin', 'curator']);

it('hides the members panel from editors and publishers', function (string $role): void {
    $group = adminAuthGroup();

    $this->actingAs(adminAuthUser($role));

    expect(UsersRelationManager::canViewForRecord($group, EditGroup::class))->toBeFalse();
})->with(['editor', 'publisher']);
