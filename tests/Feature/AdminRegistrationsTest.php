<?php

/**
 * The registration screens: App\Filament\Resources\Registrations.
 */

declare(strict_types=1);

// cspell:ignore passcal heroicon firstname lastname waitlisted waitlist

use App\Filament\Resources\Registrations\RegistrationResource;
use App\Models\Event;
use App\Models\Group;
use App\Models\Registration;
use App\Models\User;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/** @param  array<string, mixed>  $attributes */
function signup(array $attributes = [], ?Event $event = null): Registration
{
    static $n = 0;
    $n++;

    return Registration::create(array_merge([
        'event_id' => ($event ?? consoleEvent(['has_registration' => true]))->id, 'firstname' => "First{$n}",
        'lastname' => 'Last', 'email' => "p{$n}@test.test", 'attending' => 1, 'status' => 'confirmed', 'cancel_token' => "token-{$n}",
    ], $attributes));
}

/** @return Testable<Component> */
function signupList(): Testable
{
    return Livewire::test(RegistrationResource::getPages()['index']->getPage());
}

it('shows an editor only their own groups registrations, and curators and admins all', function (): void {
    $own = signup();
    $other = signup(event: consoleEvent(['group_id' => Group::create(['name' => 'O', 'slug' => 'o', 'timezone' => 'UTC'])->id]));
    $seen = fn (): array => RegistrationResource::getEloquentQuery()->orderBy('id')->pluck('id')->all();

    foreach (['editor' => [$own->id], 'curator' => [$own->id, $other->id]] as $role => $expected) {
        $user = User::create(['name' => $role, 'email' => "{$role}@test.test", 'password' => 'x']);
        $own->event->group->users()->attach($user, ['role' => $role]);
        $this->actingAs($user);
        expect($seen())->toBe($expected);
    }

    actingAsPanelAdmin();
    expect($seen())->toBe([$own->id, $other->id]);
});

it('offers list, create and edit screens for registrations', function (): void {
    actingAsPanelAdmin();
    $record = signup();

    expect(array_keys(RegistrationResource::getPages()))->toBe(['index', 'create', 'edit'])
        ->and(actionNames(headerActionsOf(signupList())))->toBe(['CreateAction'])
        ->and(actionNames(headerActionsOf(
            Livewire::test(RegistrationResource::getPages()['edit']->getPage(), ['record' => $record->id])
        )))->toBe(['DeleteAction']);

    $form = schemaOf(Livewire::test(RegistrationResource::getPages()['create']->getPage()));

    expect(formShape($form))->toBe([
        'event_id' => 'Select Event: required',
        'event_instance_id' => 'TextInput Event instance id: numeric',
        'firstname' => 'TextInput Firstname: required',
        'lastname' => 'TextInput Lastname: required',
        'email' => 'TextInput Email address: required email',
        'phone' => 'TextInput Phone:',
        'attending' => 'TextInput Attending: required default=1 numeric',
        'comments' => 'TextInput Comments:',
        'status' => "TextInput Status: required default='confirmed'",
    ])->and(narrowTo($form->getFlatFields()['phone'], TextInput::class)->isTel())->toBeTrue();
});

it('lists who registered for what, newest first', function (): void {
    actingAsPanelAdmin();
    $this->travelTo('2027-03-01 09:30:00');
    $old = signup();
    $this->travelTo('2027-03-02 09:30:00');
    $new = signup();

    $list = signupList()
        ->assertCanSeeTableRecords([$new, $old], inOrder: true)
        ->assertTableColumnFormattedStateSet('created_at', 'Mar 1, 2027 9:30am', $old);
    $table = tableOf($list);

    expect(tableShape($table))->toBe([
        'columns' => [
            'event.title' => 'Event: search',
            'firstname' => 'First: search',
            'lastname' => 'Last: search',
            'email' => 'Email: search',
            'attending' => 'Attending: numeric',
            'status' => 'Status: badge',
            'created_at' => 'Registered: sort datetime',
        ],
        'filters' => ['event', 'status'],
        'record' => ['Action'],
        'toolbar' => ['BulkActionGroup' => ['BulkAction', 'BulkAction']],
    ])
        ->and(narrowTo($table->getColumn('event.title'), TextColumn::class)->getCharacterLimit())->toBe(40)
        ->and(narrowTo($table->getFilter('status'), SelectFilter::class)->getOptions())->toBe([
            'confirmed' => 'Confirmed', 'waitlisted' => 'Waitlisted',
            'cancelled' => 'Cancelled', 'attended' => 'Attended', 'no_show' => 'No-show',
        ]);
});

it('colors a registration by status', function (string $status, string $color): void {
    actingAsPanelAdmin();

    expect(narrowTo(tableOf(signupList())->getColumn('status'), TextColumn::class)->getColor($status))->toBe($color);
})->with([
    ['confirmed', 'success'],
    ['waitlisted', 'warning'],
    ['cancelled', 'gray'],
    ['attended', 'info'],
    ['no_show', 'danger'],
]);

it('cancels on confirmation, moving the next person off the waitlist', function (): void {
    actingAsPanelAdmin();
    $event = consoleEvent(['has_registration' => true, 'registration_limit' => 1, 'has_wait_list' => true]);
    $confirmed = signup(event: $event);
    $waiting = signup(['status' => 'waitlisted'], $event);
    $done = signup(['status' => 'cancelled'], $event);

    $list = signupList()
        ->assertTableActionVisible('cancel', $confirmed)
        ->assertTableActionVisible('cancel', $waiting)
        ->assertTableActionHidden('cancel', $done);
    $cancel = singleActions(tableOf($list)->getRecordActions())[0];

    expect([$cancel->getName(), $cancel->getLabel(), $cancel->getIcon(), $cancel->getColor(), $cancel->isConfirmationRequired()])
        ->toBe(['cancel', 'Cancel', 'heroicon-o-x-circle', 'danger', true]);

    $list->callTableAction('cancel', $confirmed);

    expect(stored($confirmed)->status)->toBe('cancelled')
        ->and(stored($waiting)->status)->toBe('confirmed');
});

it('marks the selected registrations attended or not shown', function (string $action, string $label, string $status): void {
    actingAsPanelAdmin();
    $one = signup();
    $two = signup();
    $untouched = signup();

    $list = signupList();

    expect(present(tableOf($list)->getBulkAction($action))->getLabel())->toBe($label);

    $list->callTableBulkAction($action, [$one, $two]);

    expect([stored($one)->status, stored($two)->status, stored($untouched)->status])
        ->toBe([$status, $status, 'confirmed']);
})->with([
    ['markAttended', 'Mark attended', 'attended'],
    ['markNoShow', 'Mark no-show', 'no_show'],
]);

it('exports the listed registrations as CSV, named for the day', function (): void {
    actingAsPanelAdmin();
    $this->travelTo('2027-03-01 09:30:00');
    signup(['firstname' => 'Ada', 'phone' => '555 0100', 'attending' => 2, 'comments' => 'Front row, please'], consoleEvent(['title' => 'Talk']));
    signup(['firstname' => 'Bo', 'status' => 'cancelled']);

    $list = signupList();
    $export = singleActions(tableOf($list)->getHeaderActions())[0];

    expect([$export->getName(), $export->getLabel(), $export->getIcon()])->toBe(['export', 'Export CSV', 'heroicon-o-arrow-down-tray']);

    $list->filterTable('status', 'confirmed')
        ->callTableAction('export')
        ->assertFileDownloaded('registrations-2027-03-01.csv', implode("\n", [
            'Event,"First name","Last name",Email,Phone,Attending,Status,Comments,"Registered at"',
            'Talk,Ada,Last,'.Registration::where('firstname', 'Ada')->firstOrFail()->email.',"555 0100",2,confirmed,"Front row, please","2027-03-01 09:30:00"',
            '',
        ]));
});

it('neutralizes a value a spreadsheet would read as a formula when it exports', function (string $value): void {
    actingAsPanelAdmin();
    $this->travelTo('2027-03-01 09:30:00');
    signup(['firstname' => $value, 'comments' => $value], consoleEvent(['title' => $value]));
    // A tab or a carriage return makes the CSV writer enclose the field in quotes.
    $cell = "'{$value}";
    $cell = preg_match('/[\t\r]/', $cell) === 1 ? "\"{$cell}\"" : $cell;

    signupList()
        ->callTableAction('export')
        ->assertFileDownloaded('registrations-2027-03-01.csv', implode("\n", [
            'Event,"First name","Last name",Email,Phone,Attending,Status,Comments,"Registered at"',
            "{$cell},{$cell},Last,".Registration::firstOrFail()->email.",,1,confirmed,{$cell},\"2027-03-01 09:30:00\"",
            '',
        ]));
})->with([
    'an equals sign' => ['=1+1'],
    'a plus sign' => ['+2'],
    'a minus sign' => ['-3'],
    'an at sign' => ['@x'],
    'a tab' => ["\tx"],
    'a carriage return' => ["\rx"],
]);

it('leaves a value that only contains a formula character alone when it exports', function (): void {
    actingAsPanelAdmin();
    $this->travelTo('2027-03-01 09:30:00');
    signup(['firstname' => 'a=b', 'comments' => ''], consoleEvent(['title' => 'x-y']));

    signupList()
        ->callTableAction('export')
        ->assertFileDownloaded('registrations-2027-03-01.csv', implode("\n", [
            'Event,"First name","Last name",Email,Phone,Attending,Status,Comments,"Registered at"',
            'x-y,a=b,Last,'.Registration::firstOrFail()->email.',,1,confirmed,,"2027-03-01 09:30:00"',
            '',
        ]));
});

it('creates a registration from the admin form with a cancel token of its own', function (): void {
    actingAsPanelAdmin();
    $event = consoleEvent(['has_registration' => true]);
    $create = fn (string $email): Testable => Livewire::test(RegistrationResource::getPages()['create']->getPage())
        ->fillForm([
            'event_id' => $event->id, 'firstname' => 'Ada', 'lastname' => 'Lovelace', 'email' => $email,
            'attending' => 2, 'status' => 'waitlisted',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $create('ada@test.test');
    $create('ada2@test.test');

    $first = Registration::where('email', 'ada@test.test')->sole();
    $second = Registration::where('email', 'ada2@test.test')->sole();

    expect(strlen((string) $first->cancel_token))->toBe(40)
        ->and($first->cancel_token)->not->toBe($second->cancel_token)
        ->and($first->only(['event_id', 'attending', 'status']))->toBe(['event_id' => $event->id, 'attending' => 2, 'status' => 'waitlisted']);
});
