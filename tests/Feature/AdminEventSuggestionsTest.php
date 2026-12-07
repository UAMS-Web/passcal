<?php

/**
 * The event suggestion screens: App\Filament\Resources\EventSuggestions.
 */

declare(strict_types=1);

// cspell:ignore passcal heroicon

use App\Filament\Resources\EventSuggestions\EventSuggestionResource;
use App\Models\Event;
use App\Models\EventSuggestion;
use App\Models\Group;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function suggestionGroup(string $slug): Group
{
    return Group::firstOrCreate(['slug' => $slug], ['name' => "Group {$slug}", 'timezone' => 'America/Chicago']);
}

/** @param  array<string, mixed>  $attributes */
function suggestion(string $from = 'from', string $to = 'to', array $attributes = [], string $title = 'Talk'): EventSuggestion
{
    $event = consoleEvent(['group_id' => suggestionGroup($from)->id, 'title' => $title]);

    return EventSuggestion::create(array_merge(
        ['event_id' => $event->id, 'to_group_id' => suggestionGroup($to)->id, 'status' => 'pending'],
        $attributes,
    ));
}

function suggestionUser(string $role, string $group): User
{
    $user = User::create(['name' => "{$role}-{$group}", 'email' => "{$role}{$group}@test.test", 'password' => 'x']);
    suggestionGroup($group)->users()->attach($user, ['role' => $role]);

    return $user;
}

/** @return Testable<Component> */
function suggestionList(): Testable
{
    return Livewire::test(EventSuggestionResource::getPages()['index']->getPage());
}

/** @return list<int> */
function suggestionsSeen(): array
{
    return EventSuggestionResource::getEloquentQuery()->orderBy('id')->pluck('id')->all();
}

it('shows editors and publishers what was sent from or to their groups, and others everything', function (): void {
    $out = suggestion('mine', 'other');
    $in = suggestion('other', 'mine');
    $neither = suggestion('other', 'third');
    $all = [$out->id, $in->id, $neither->id];

    foreach (['editor', 'publisher'] as $role) {
        $this->actingAs(suggestionUser($role, 'mine'));
        expect(suggestionsSeen())->toBe([$out->id, $in->id]);
    }

    $this->actingAs(suggestionUser('curator', 'elsewhere'));
    expect(suggestionsSeen())->toBe($all);

    actingAsPanelAdmin();
    expect(suggestionsSeen())->toBe($all);
});

it('offers list, create and edit screens for suggestions', function (): void {
    actingAsPanelAdmin();
    $record = suggestion();

    expect(array_keys(EventSuggestionResource::getPages()))->toBe(['index', 'create', 'edit'])
        ->and(actionNames(headerActionsOf(suggestionList())))->toBe(['CreateAction'])
        ->and(actionNames(headerActionsOf(
            Livewire::test(EventSuggestionResource::getPages()['edit']->getPage(), ['record' => $record->id])
        )))->toBe(['DeleteAction'])
        ->and(formShape(schemaOf(Livewire::test(EventSuggestionResource::getPages()['create']->getPage()))))->toBe([
            'event_id' => 'Select Event: required',
            'to_group_id' => 'Select To group: required',
            'suggested_by' => 'TextInput Suggested by: numeric',
            'status' => "TextInput Status: required default='pending'",
        ]);
});

it('lists where each suggestion comes from and goes to, newest first', function (): void {
    actingAsPanelAdmin();
    $by = User::create(['name' => 'Sender', 'email' => 's@test.test', 'password' => 'x']);
    $this->travelTo('2027-03-01 12:00:00');
    $old = suggestion(attributes: ['suggested_by' => $by->id], title: 'An event with a title longer than forty-five characters in all');
    $this->travelTo('2027-03-02 12:00:00');
    $new = suggestion(title: 'Newer');

    $list = suggestionList()
        ->assertCanSeeTableRecords([$new, $old], inOrder: true)
        ->assertTableColumnStateSet('event.group.name', 'Group from', $old)
        ->assertTableColumnStateSet('toGroup.name', 'Group to', $old)
        ->assertTableColumnStateSet('suggestedBy.name', 'Sender', $old)
        ->assertTableColumnFormattedStateSet('created_at', 'Mar 1, 2027', $old);
    $table = tableOf($list);

    expect(tableShape($table))->toBe([
        'columns' => [
            'event.title' => 'Event: search',
            'event.group.name' => 'From:',
            'toGroup.name' => 'Suggested to:',
            'suggestedBy.name' => 'By:',
            'status' => 'Status: badge',
            'created_at' => 'Created at: sort datetime',
        ],
        'filters' => ['status'],
        'record' => ['Action', 'Action', 'Action'],
        'toolbar' => [],
    ])
        ->and(narrowTo($table->getColumn('event.title'), TextColumn::class)->getCharacterLimit())->toBe(45)
        ->and(narrowTo($table->getFilter('status'), SelectFilter::class)->getOptions())->toBe([
            'pending' => 'Pending', 'accepted_linked' => 'Accepted (linked)',
            'accepted_copy' => 'Accepted (copy)', 'declined' => 'Declined',
        ]);
});

it('colors a suggestion by status', function (string $status, string $color): void {
    actingAsPanelAdmin();

    expect(narrowTo(tableOf(suggestionList())->getColumn('status'), TextColumn::class)->getColor($status))->toBe($color);
})->with([
    ['pending', 'warning'],
    ['declined', 'gray'],
    ['accepted_copy', 'success'],
]);

it('offers to accept or decline a pending suggestion to those who can publish for the group it went to', function (): void {
    $record = suggestion();
    $handled = suggestion(attributes: ['status' => 'declined']);
    $actions = ['acceptLinked', 'acceptCopy', 'decline'];

    $this->actingAs(suggestionUser('publisher', 'to'));
    $list = suggestionList();

    foreach ($actions as $action) {
        $list->assertTableActionVisible($action, $record)->assertTableActionHidden($action, $handled);
    }

    // A publisher where the event came from, only an editor where it went.
    $user = suggestionUser('publisher', 'from');
    suggestionGroup('to')->users()->attach($user, ['role' => 'editor']);
    $this->actingAs($user);
    $list = suggestionList();

    foreach ($actions as $action) {
        $list->assertTableActionHidden($action, $record);
    }
});

it('describes each choice', function (): void {
    actingAsPanelAdmin();
    $shown = array_map(
        fn (Action|ActionGroup $action): array => [$action->getName(), $action->getLabel(), $action->getIcon(), $action->getTooltip(), $action->getColor()],
        tableOf(suggestionList())->getRecordActions(),
    );

    expect($shown)->toBe([
        ['acceptLinked', 'Accept as linked', 'heroicon-o-link', 'Stays in sync with the original event', null],
        ['acceptCopy', 'Accept as copy', 'heroicon-o-document-duplicate', 'Independent copy you can edit freely', null],
        ['decline', 'Decline', 'heroicon-o-x-circle', null, 'danger'],
    ]);
});

it('accepts a suggestion as a linked or an independent copy, and says which', function (
    string $action,
    string $status,
    bool $linked,
    string $message,
): void {
    actingAsPanelAdmin();
    $record = suggestion();

    suggestionList()->callTableAction($action, $record);

    $copy = Event::where('group_id', suggestionGroup('to')->id)->sole();

    expect($record->fresh()->status)->toBe($status)
        ->and($copy->origin_event_id)->toBe($linked ? $record->event_id : null);
    Notification::assertNotified(Notification::make()->success()->title($message));
})->with([
    ['acceptLinked', 'accepted_linked', true, 'Accepted as linked copy'],
    ['acceptCopy', 'accepted_copy', false, "Copied \u{2014} find it in Events as pending"],
]);

it('declines a suggestion without copying the event', function (): void {
    actingAsPanelAdmin();
    $record = suggestion();

    suggestionList()->callTableAction('decline', $record);

    expect($record->fresh()->status)->toBe('declined')
        ->and(Event::where('group_id', suggestionGroup('to')->id)->exists())->toBeFalse();
});

it('offers no choice when nobody is signed in', function (): void {
    actingAsPanelAdmin();
    $record = suggestion();
    $actions = tableOf(suggestionList())->getRecordActions();

    auth()->logout();

    foreach ($actions as $action) {
        expect($action->record($record)->isVisible())->toBeFalse();
    }
});
