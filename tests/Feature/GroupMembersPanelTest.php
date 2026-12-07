<?php

/**
 * The members panel on a group's admin page:
 * App\Filament\Resources\Groups\RelationManagers\UsersRelationManager.
 */

declare(strict_types=1);

// cspell:ignore passcal ucfirst heroicon

use App\Filament\Resources\Groups\GroupResource;
use App\Filament\Resources\Groups\Pages\EditGroup;
use App\Filament\Resources\Groups\RelationManagers\UsersRelationManager;
use App\Models\Group;
use App\Models\User;
use Filament\Actions\AttachAction;
use Filament\Forms\Components\Select;
use Filament\Tables\Columns\TextColumn;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function membersGroup(): Group
{
    return Group::firstOrCreate(['slug' => 'm'], ['name' => 'M', 'timezone' => 'America/Chicago']);
}

function member(string $role, string $name = 'm'): User
{
    $user = User::create(['name' => "{$name}-{$role}", 'username' => "{$name}{$role}", 'email' => "{$name}{$role}@test.test", 'password' => 'x']);
    membersGroup()->users()->attach($user, ['role' => $role]);

    return $user;
}

/** @return Testable<Component> */
function membersPanel(): Testable
{
    return Livewire::test(UsersRelationManager::class, ['ownerRecord' => membersGroup(), 'pageClass' => EditGroup::class]);
}

it('is the panel on a group page', function (): void {
    expect(GroupResource::getRelations())->toBe([UsersRelationManager::class]);
});

it('is shown to global admins and curators only', function (): void {
    $shown = fn (): bool => UsersRelationManager::canViewForRecord(membersGroup(), EditGroup::class);

    expect($shown())->toBeFalse();

    foreach (['editor' => false, 'publisher' => false, 'curator' => true] as $role => $expected) {
        $this->actingAs(member($role));
        expect($shown())->toBe($expected);
    }

    actingAsPanelAdmin();
    expect($shown())->toBeTrue();
});

it('is titled Members and lists name, username, email, role and global admin', function (): void {
    actingAsPanelAdmin();
    $panel = tableOf(membersPanel());

    expect(UsersRelationManager::getTitle(membersGroup(), EditGroup::class))->toBe('Members')
        ->and(UsersRelationManager::getIcon(membersGroup(), EditGroup::class))->toBe('heroicon-o-user-group')
        ->and(tableShape($panel))->toBe([
            'columns' => [
                'name' => 'Name: search',
                'username' => 'Username: search toggle',
                'email' => 'Email: search',
                'role' => 'Role: badge',
                'is_admin' => 'Global admin: toggle boolean',
            ],
            'filters' => [],
            'record' => ['EditAction', 'DetachAction'],
            'toolbar' => ['BulkActionGroup' => ['DetachBulkAction']],
        ])
        ->and($panel->getRecordTitle(member('editor')))->toBe('m-editor');
});

it('shows each member role capitalized, in a color by role', function (string $role, string $label, string $color): void {
    actingAsPanelAdmin();
    $user = member($role);

    $panel = membersPanel()
        ->assertTableColumnStateSet('role', $role, $user)
        ->assertTableColumnFormattedStateSet('role', $label, $user);

    expect(narrowTo(tableOf($panel)->getColumn('role'), TextColumn::class)->getColor($role))->toBe($color);
})->with([
    ['admin', 'Admin', 'danger'],
    ['curator', 'Curator', 'warning'],
    ['publisher', 'Publisher', 'success'],
    ['editor', 'Editor', 'gray'],
]);

it('offers to attach a user by name, username or email, as an editor by default', function (): void {
    actingAsPanelAdmin();
    $panel = membersPanel();
    $headerActions = tableOf($panel)->getHeaderActions();
    $attach = $headerActions[0];

    expect(actionNames($headerActions))->toBe(['AttachAction'])
        ->and(narrowTo($attach, AttachAction::class)->isRecordSelectPreloaded())->toBeTrue()
        ->and(narrowTo($attach, AttachAction::class)->getRecordSelectSearchColumns())->toBe(['name', 'username', 'email']);

    $user = User::create(['name' => 'New', 'email' => 'new@test.test', 'password' => 'x']);

    $panel->mountTableAction('attach')
        ->setTableActionData(['recordId' => $user->id])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect(membersGroup()->users()->findOrFail($user->id)->pivot->role)->toBe('editor');

    $form = schemaOf($panel->mountTableAction('attach'), 'mountedActionSchema0');

    expect(formShape($form))->toBe([
        'recordId' => 'Select User: required',
        'role' => "Select Role: required default='editor'",
    ])->and(narrowTo($form->getFlatFields()['role'], Select::class)->getOptions())->toBe(Group::ROLES);
});

it('changes a role from the row, and requires one', function (): void {
    actingAsPanelAdmin();
    $user = member('editor');
    $panel = membersPanel();

    $form = schemaOf($panel->mountTableAction('edit', $user), 'mountedActionSchema0');

    expect(tableOf($panel)->getRecordActions()[0]->getLabel())->toBe('Change role')
        ->and(formShape($form))->toBe(['role' => "Select Role: required default='editor'"])
        ->and(narrowTo($form->getFlatFields()['role'], Select::class)->getOptions())->toBe(Group::ROLES);

    $panel->setTableActionData(['role' => 'publisher'])->callMountedTableAction()->assertHasNoTableActionErrors();

    expect(membersGroup()->users()->findOrFail($user->id)->pivot->role)->toBe('publisher');
});
