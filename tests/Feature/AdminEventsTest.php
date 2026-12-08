<?php

/**
 * The event screens: App\Filament\Resources\Events.
 */

declare(strict_types=1);

// cspell:ignore passcal heroicon blockquote rrule unpublishing Waitlist Dont

use App\Filament\Resources\Events\EventResource;
use App\Models\Event;
use App\Models\EventSuggestion;
use App\Models\Group;
use App\Models\Place;
use App\Models\User;
use App\Services\Accessibility\ContentChecker;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Livewire\Notifications;
use Filament\Notifications\Notification;
use Filament\Notifications\NotificationMailbox;
use Filament\Schemas\Components\Section;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

/** A description whose heading level fails the gate. */
const FAILING_DESCRIPTION = '<h2>Too high</h2>';

function eventUser(string $role, Group $group): User
{
    $user = User::create(['name' => $role, 'email' => "{$role}{$group->slug}@test.test", 'password' => 'x']);
    $group->users()->attach($user, ['role' => $role]);

    return $user;
}

function eventGroup(string $slug, ?string $name = null): Group
{
    return Group::firstOrCreate(['slug' => $slug], ['name' => $name ?? $slug, 'timezone' => 'America/Chicago']);
}

/** @return Testable<Component> */
function eventPage(string $page, ?Event $record = null): Testable
{
    return Livewire::test(
        EventResource::getPages()[$page]->getPage(),
        $record instanceof Event ? ['record' => $record->id] : [],
    );
}

/** The messages the gate gives for an event, joined as the notifications show them. */
function gateMessages(Event $event): string
{
    return implode("\n\n", array_column(app(ContentChecker::class)->check(stored($event))->failures, 'message'));
}

/** @return array<mixed> */
function sentNotificationTitles(): array
{
    app(NotificationMailbox::class)->flush();

    $shown = new Notifications;
    $shown->mount();
    $shown->pullNotifications();

    return $shown->notifications->map(fn (mixed $n): string => (string) narrowTo($n, Notification::class)->getTitle())->values()->all();
}

/** @return array<string, mixed> */
/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function newEventData(array $overrides = []): array
{
    return array_merge([
        'title' => 'Seminar', 'group_id' => eventGroup('console')->id, 'starts_at' => '2027-03-05 12:00:00',
        'status' => 'published', 'visibility' => 'public', 'timezone' => 'America/Chicago',
    ], $overrides);
}

beforeEach(function (): void {
    $this->travelTo('2027-03-01 12:00:00');
    actingAsPanelAdmin();
});

it('counts upcoming events failing the accessibility checks on the menu', function (): void {
    expect(EventResource::getNavigationBadge())->toBeNull()
        ->and(EventResource::getNavigationBadgeColor())->toBe('danger');

    consoleEvent(['a11y_status' => 'failed'])->instances()->create(['starts_at' => '2027-03-01 12:00:00']);
    consoleEvent(['a11y_status' => 'failed'])->instances()->create(['starts_at' => '2027-03-01 11:59:59']);
    consoleEvent(['a11y_status' => 'passed'])->instances()->create(['starts_at' => '2027-03-02 12:00:00']);

    expect(EventResource::getNavigationBadge())->toBe('1');
});

it('shows editors and publishers their groups events, and curators and admins all', function (): void {
    $own = consoleEvent();
    $other = consoleEvent(['group_id' => eventGroup('other')->id]);
    $seen = fn (): array => EventResource::getEloquentQuery()->orderBy('id')->pluck('id')->all();

    foreach (['editor' => [$own->id], 'publisher' => [$own->id], 'curator' => [$own->id, $other->id]] as $role => $expected) {
        $this->actingAs(eventUser($role, $own->group));
        expect($seen())->toBe($expected);
    }

    $this->actingAs(User::where('is_admin', true)->sole());
    expect($seen())->toBe([$own->id, $other->id]);
});

it('offers list, create and edit screens for events', function (): void {
    expect(array_keys(EventResource::getPages()))->toBe(['index', 'create', 'edit'])
        ->and(actionNames(headerActionsOf(eventPage('index'))))->toBe(['CreateAction'])
        ->and(actionNames(headerActionsOf(eventPage('edit', consoleEvent()))))->toBe(['DeleteAction']);
});

it('lists events latest start first, with their status and accessibility status', function (): void {
    $old = consoleEvent(['starts_at' => '2027-03-02 13:30:00', 'title' => 'A title that runs well past the forty-five characters a list shows']);
    $new = consoleEvent(['starts_at' => '2027-03-03 13:30:00']);

    $list = eventPage('index')
        ->assertCanSeeTableRecords([$new, $old], inOrder: true)
        ->assertTableColumnFormattedStateSet('starts_at', 'Mar 2, 2027 1:30pm', $old);
    $table = tableOf($list);

    expect(tableShape($table))->toBe([
        'columns' => [
            'title' => 'Title: search',
            'group.name' => 'Group: sort',
            'starts_at' => 'Starts at: sort datetime',
            'recurrence' => 'Recurrence: badge',
            'status' => 'Status: badge',
            'a11y_status' => 'A11y: badge',
            'is_starred' => '★: toggle boolean',
        ],
        'filters' => ['group', 'status', 'a11y_status'],
        'record' => ['Action', 'Action', 'Action', 'EditAction'],
        'toolbar' => [],
    ])
        ->and(narrowTo($table->getColumn('title'), TextColumn::class)->getCharacterLimit())->toBe(45)
        ->and(narrowTo($table->getFilter('status'), SelectFilter::class)->getOptions())->toBe([
            'published' => 'Published', 'pending' => 'Pending', 'hidden' => 'Hidden', 'draft' => 'Draft',
        ])
        ->and(present($table->getFilter('a11y_status'))->getLabel())->toBe('A11y status')
        ->and(narrowTo($table->getFilter('a11y_status'), SelectFilter::class)->getOptions())->toBe([
            'passed' => 'Passed', 'failed' => 'Failed', 'legacy' => 'Legacy (imported)', 'unchecked' => 'Unchecked',
        ]);
});

it('colors the list badges', function (string $column, string $state, string $color): void {
    expect(narrowTo(tableOf(eventPage('index'))->getColumn($column), TextColumn::class)->getColor($state))->toBe($color);
})->with([
    ['recurrence', 'none', 'gray'],
    ['recurrence', 'rrule', 'info'],
    ['status', 'published', 'success'],
    ['status', 'pending', 'warning'],
    ['status', 'draft', 'gray'],
    ['a11y_status', 'passed', 'success'],
    ['a11y_status', 'failed', 'danger'],
    ['a11y_status', 'legacy', 'warning'],
    ['a11y_status', 'unchecked', 'gray'],
]);

it('offers publishing to those who may, and a re-check for what is published', function (): void {
    $draft = consoleEvent(['status' => 'draft']);
    $published = consoleEvent();

    eventPage('index')
        ->assertTableActionVisible('publish', $draft)->assertTableActionHidden('publish', $published)
        ->assertTableActionVisible('recheck', $published)->assertTableActionHidden('recheck', $draft);

    $this->actingAs(eventUser('editor', $draft->group));
    eventPage('index')->assertTableActionHidden('publish', $draft);

    $this->actingAs(eventUser('publisher', $draft->group));
    $actions = tableOf(eventPage('index')->assertTableActionVisible('publish', $draft))->getRecordActions();

    expect(array_map(
        fn (Action $a): array => [$a->getName(), $a->getLabel(), $a->getIcon()],
        array_slice(singleActions($actions), 0, 3),
    ))->toBe([
        ['publish', 'Publish', 'heroicon-o-check-circle'],
        ['suggest', 'Suggest to group', 'heroicon-o-share'],
        ['recheck', 'Re-check a11y', 'heroicon-o-shield-check'],
    ]);

    auth()->logout();
    expect($actions[0]->record($draft)->isVisible())->toBeFalse();
});

it('publishes an event that passes the checks and blocks one that does not', function (): void {
    $good = consoleEvent(['status' => 'draft']);
    $bad = consoleEvent(['status' => 'draft', 'description' => FAILING_DESCRIPTION.'<a href="https://uams.edu"></a>']);

    eventPage('index')->callTableAction('publish', $good);
    Notification::assertNotified(Notification::make()->success()->title('Event published'));

    eventPage('index')->callTableAction('publish', $bad);
    Notification::assertNotified(
        Notification::make()->danger()->title('Publishing blocked: fix these accessibility issues')->body(gateMessages($bad))->persistent(),
    );

    expect(stored($good)->status)->toBe('published')->and(stored($bad)->status)->toBe('draft')
        ->and(gateMessages($bad))->toContain("\n\n");
});

it('re-checks a published event and unpublishes it when it now fails', function (): void {
    $good = consoleEvent();
    $bad = consoleEvent(['description' => FAILING_DESCRIPTION.'<a href="https://uams.edu"></a>']);

    eventPage('index')->callTableAction('recheck', $good);
    Notification::assertNotified(Notification::make()->success()->title('Accessibility checks pass')->body(''));

    eventPage('index')->callTableAction('recheck', $bad);
    Notification::assertNotified(
        Notification::make()->danger()->title('Unpublished: accessibility issues found')->body(gateMessages($bad)),
    );

    expect(stored($good)->status)->toBe('published')->and(stored($bad)->status)->toBe('pending');
});

it('suggests an event to another group chosen by name', function (): void {
    $event = consoleEvent();
    $zoo = eventGroup('zoo', 'Zoology');
    $art = eventGroup('art', 'Art');

    $list = eventPage('index')->mountTableAction('suggest', $event);
    $select = schemaOf($list, 'mountedActionSchema0')->getFlatFields()['group_id'];

    expect($select->getLabel())->toBe('Suggest to')
        ->and(narrowTo($select, Select::class)->getOptions())->toBe([$art->id => 'Art', $zoo->id => 'Zoology'])
        ->and(narrowTo($select, Select::class)->isSearchable())->toBeTrue()
        ->and($select->isRequired())->toBeTrue();

    $list->setTableActionData(['group_id' => $zoo->id])->callMountedTableAction();

    $suggestion = EventSuggestion::sole();

    expect([$suggestion->event_id, $suggestion->to_group_id, $suggestion->suggested_by])
        ->toBe([$event->id, $zoo->id, auth()->id()]);
    Notification::assertNotified(Notification::make()->success()->title('Suggestion sent'));
});

it('creates an event with its dates and accessibility verdict', function (): void {
    eventPage('create')->fillForm(newEventData())->call('create')->assertHasNoFormErrors();

    $event = Event::sole();

    expect($event->status)->toBe('published')->and($event->a11y_status)->toBe('passed')
        ->and($event->instances()->count())->toBe(1);
    Notification::assertNotNotified('Saved, but not published: fix these accessibility issues');
});

const VAGUE_LINK = '<p><a href="https://uams.edu">click here</a></p>';

it('saves a failing new event without publishing it, and says what to fix', function (string $status, string $saved): void {
    eventPage('create')
        ->fillForm(newEventData(['status' => $status, 'description' => VAGUE_LINK]))
        ->call('create')->assertHasNoFormErrors();

    $event = Event::sole();

    expect($event->status)->toBe($saved)->and($event->a11y_status)->toBe('failed')
        ->and($event->instances()->count())->toBe(1);
    Notification::assertNotified(
        Notification::make()->danger()->title('Saved, but not published: fix these accessibility issues')->body(gateMessages($event))->persistent(),
    );
})->with([
    'asked to publish' => ['published', 'pending'],
    'a draft' => ['draft', 'draft'],
]);

it('saves an event that has a time zone outside the two listed', function (): void {
    $event = consoleEvent(['timezone' => 'UTC']);

    $page = eventPage('edit', $event)->fillForm(['title' => 'Renamed'])->call('save')->assertHasNoFormErrors();

    expect(stored($event)->title)->toBe('Renamed')->and(stored($event)->timezone)->toBe('UTC')
        ->and(narrowTo(schemaOf($page)->getFlatFields()['timezone'], Select::class)->getOptions())->toBe([
            'America/Chicago' => 'Central (America/Chicago)', 'America/New_York' => 'Eastern (America/New_York)', 'UTC' => 'UTC',
        ]);
});

it('keeps an edited event published while it passes', function (): void {
    $event = consoleEvent(['timezone' => 'America/Chicago']);

    eventPage('edit', $event)->fillForm(['title' => 'Renamed'])->call('save')->assertHasNoFormErrors();

    expect(stored($event)->status)->toBe('published')->and(stored($event)->a11y_status)->toBe('passed')
        ->and($event->instances()->count())->toBe(1);
    // One read of the mailbox empties it, so compare everything that was sent.
    expect(sentNotificationTitles())->toBe(['Saved']);
});

it('says what to fix after a failing edit, unpublishing a published event', function (string $status, string $saved, string $title): void {
    $event = consoleEvent(['timezone' => 'America/Chicago', 'status' => $status, 'description' => '<p><a href="https://uams.edu"></a></p><p><a href="https://uams.edu">here</a></p>']);

    eventPage('edit', $event)->fillForm(['description' => VAGUE_LINK, 'title' => 'Renamed'])->call('save')->assertHasNoFormErrors();

    expect(stored($event)->status)->toBe($saved)->and($event->instances()->count())->toBe(1);
    Notification::assertNotified(Notification::make()->danger()->title($title)->body(gateMessages($event))->persistent());
})->with([
    'published' => ['published', 'pending', 'Unpublished: fix these accessibility issues'],
    'a draft' => ['draft', 'draft', 'Accessibility issues to fix before publishing'],
]);

it('lays out the event form in named sections', function (): void {
    $form = schemaOf(eventPage('create'));

    expect(formShape($form))->toBe([
        'title' => 'TextInput Title: required',
        'group_id' => 'Select Calendar: required',
        'url' => 'TextInput More-info URL:',
        'summary' => 'Textarea Summary:',
        'description' => 'RichEditor Description:',
        'starts_at' => 'DateTimePicker Starts at: required',
        'ends_at' => 'DateTimePicker Ends at:',
        'timezone' => "Select Timezone: required default='America/Chicago'",
        'is_all_day' => 'Toggle All-day event: default=false',
        'is_multi_day' => 'Toggle Multi-day event: default=false',
        'location_text' => 'TextInput Location:',
        'place_id' => 'Select Saved place:',
        'is_online' => 'Toggle Online event: default=false',
        'online_url' => 'TextInput Join URL:',
        'online_button_label' => 'TextInput Join button label:',
        'online_instructions' => 'RichEditor Online instructions:',
        'contact_name' => 'TextInput Contact name:',
        'contact_email' => 'TextInput Contact email: email',
        'contact_phone' => 'TextInput Contact phone:',
        'cost' => 'TextInput Cost:',
        'status' => "Select Status: required default='draft'",
        'visibility' => "Select Visibility: required default='public'",
        'slug' => 'TextInput Slug:',
        'is_starred' => 'Toggle Featured: default=false',
        'is_canceled' => 'Toggle Canceled: default=false',
        'has_registration' => 'Toggle Enable registration: default=false',
        'registration_limit' => 'TextInput Registration limit: numeric',
        'has_wait_list' => 'Toggle Waitlist when full: default=false',
        'wait_list_limit' => 'TextInput Wait list limit: numeric',
        'registration_opens_at' => 'DateTimePicker Registration opens at:',
        'registration_closes_at' => 'DateTimePicker Registration closes at:',
    ]);

    $sections = collect($form->getFlatComponents(withHidden: true))
        ->filter(fn (object $c): bool => $c instanceof Section)
        ->mapWithKeys(fn (Section $c): array => [plainText($c->getHeading()) => [$c->getColumns()['lg'] ?? null, $c->isCollapsed()]])
        ->all();

    expect($sections)->toBe([
        'Event' => [2, false], 'When' => [2, false], 'Where' => [2, false],
        'Contact & cost' => [3, false], 'Publishing' => [3, false], 'Registration' => [3, true],
    ]);
});

it('limits, formats and explains its fields', function (): void {
    $page = eventPage('create')
        ->assertSee('Optional link to an existing page about this event.')
        ->assertSee('Short plain-text teaser shown in listings. No formatting.')
        ->assertSee('Supports bold, italic, links, lists, headings, and quotes.')
        ->assertSee('Publishing always re-runs the accessibility checks.')
        ->assertSee('Leave blank to generate from the title.');
    $f = schemaOf($page)->getFlatFields(withHidden: true);

    expect(array_map(fn (string $name): ?int => narrowTo($f[$name], $name === 'summary' ? Textarea::class : TextInput::class)->getMaxLength(), [
        'title' => 'title', 'summary' => 'summary', 'location_text' => 'location_text', 'contact_name' => 'contact_name',
        'contact_email' => 'contact_email', 'contact_phone' => 'contact_phone', 'cost' => 'cost', 'slug' => 'slug',
    ]))->toBe([
        'title' => 255, 'summary' => 300, 'location_text' => 255, 'contact_name' => 255,
        'contact_email' => 255, 'contact_phone' => 40, 'cost' => 255, 'slug' => 255,
    ])
        ->and(narrowTo($f['url'], TextInput::class)->isUrl())->toBeTrue()
        ->and(narrowTo($f['online_url'], TextInput::class)->isUrl())->toBeTrue()
        ->and(narrowTo($f['contact_phone'], TextInput::class)->isTel())->toBeTrue()
        ->and(narrowTo($f['summary'], Textarea::class)->getRows())->toBe(2)
        ->and(narrowTo($f['starts_at'], DateTimePicker::class)->hasSeconds())->toBeFalse()
        ->and(narrowTo($f['ends_at'], DateTimePicker::class)->hasSeconds())->toBeFalse()
        ->and(narrowTo($f['registration_opens_at'], DateTimePicker::class)->hasSeconds())->toBeFalse()
        ->and(narrowTo($f['registration_closes_at'], DateTimePicker::class)->hasSeconds())->toBeFalse()
        ->and(narrowTo($f['group_id'], Select::class)->isSearchable())->toBeTrue()
        ->and(narrowTo($f['place_id'], Select::class)->isSearchable())->toBeTrue()
        ->and(narrowTo($f['registration_limit'], TextInput::class)->getMinValue())->toBe(1)
        ->and(narrowTo($f['wait_list_limit'], TextInput::class)->getMinValue())->toBe(1)
        ->and(narrowTo($f['online_button_label'], TextInput::class)->getPlaceholder())->toBe('Join online')
        ->and(narrowTo($f['cost'], TextInput::class)->getPlaceholder())->toBe('Free')
        ->and($f['cost']->getColumnSpan('lg'))->toBe(2)
        ->and(narrowTo($f['timezone'], Select::class)->getOptions())->toBe([
            'America/Chicago' => 'Central (America/Chicago)', 'America/New_York' => 'Eastern (America/New_York)',
        ])
        ->and(narrowTo($f['status'], Select::class)->getOptions())->toBe([
            'draft' => 'Draft', 'pending' => 'Pending review', 'published' => 'Published', 'hidden' => 'Hidden',
        ])
        ->and(narrowTo($f['visibility'], Select::class)->getOptions())->toBe([
            'public' => 'Everyone', 'sso' => 'UAMS login required', 'link_only' => 'Direct link only', 'group_only' => 'Group only',
        ])
        ->and(narrowTo($f['description'], RichEditor::class)->getToolbarButtons())->toBe([
            ['bold', 'italic', 'link'], ['h3'], ['bulletList', 'orderedList', 'blockquote'], ['undo', 'redo'],
        ])
        ->and(narrowTo($f['online_instructions'], RichEditor::class)->getToolbarButtons())->toBe([
            ['bold', 'italic', 'link'], ['bulletList', 'orderedList'], ['undo', 'redo'],
        ]);

    foreach (['title', 'summary', 'description', 'online_instructions'] as $full) {
        expect($f[$full]->getColumnSpan('default'))->toBe('full', $full);
    }

    foreach (['is_all_day', 'is_multi_day', 'is_online', 'is_starred', 'is_canceled', 'has_registration', 'has_wait_list'] as $toggle) {
        expect(narrowTo($f[$toggle], Toggle::class)->isInline())->toBeFalse($toggle);
    }
});

it('offers only preset places', function (): void {
    $preset = Place::create(['title' => 'Auditorium', 'is_preset' => true]);
    Place::create(['title' => 'Elsewhere', 'is_preset' => false]);

    $place = schemaOf(eventPage('create'))->getFlatFields()['place_id'];

    expect(narrowTo($place, Select::class)->getSearchResults('i'))->toBe([$preset->id => 'Auditorium'])
        ->and(narrowTo($place, Select::class)->getSearchResults('Elsewhere'))->toBe([]);
});

it('shows the online and registration fields only when they apply', function (): void {
    $online = ['online_url', 'online_button_label', 'online_instructions'];
    $registration = ['registration_limit', 'has_wait_list', 'registration_opens_at', 'registration_closes_at'];
    $page = eventPage('create');

    foreach ([...$online, ...$registration, 'wait_list_limit'] as $field) {
        $page->assertFormFieldHidden($field);
    }

    $page->fillForm(['is_online' => true, 'has_registration' => true]);

    foreach ([...$online, ...$registration] as $field) {
        $page->assertFormFieldVisible($field);
    }

    $page->assertFormFieldHidden('wait_list_limit')
        ->fillForm(['has_wait_list' => true])->assertFormFieldVisible('wait_list_limit')
        ->fillForm(['has_registration' => false])->assertFormFieldHidden('wait_list_limit');
});

it('stores the summary as trimmed plain text and cleans the rich fields', function (): void {
    eventPage('create')->fillForm(newEventData([
        'summary' => '  <b>Short</b> teaser  ',
        'description' => '<p style="color:red">Text</p>',
        'is_online' => true,
        'online_instructions' => '<p style="color:red">Dial in</p>',
    ]))->call('create')->assertHasNoFormErrors();

    $event = Event::sole();

    expect($event->summary)->toBe('Short teaser')
        ->and($event->description)->toBe('<p>Text</p>')
        ->and($event->online_instructions)->toBe('<p>Dial in</p>');
});

it('stores no summary when it is left blank', function (): void {
    eventPage('create')->fillForm(newEventData(['summary' => '   ']))->call('create')->assertHasNoFormErrors();

    expect(Event::sole()->summary)->toBeNull();
});

it('lists the accessibility failures of a saved event', function (): void {
    $failures = [['criterion' => '2.4.4', 'message' => 'Vague <link>'], ['criterion' => '1.3.1', 'message' => 'Bad heading']];
    $event = consoleEvent(['a11y_report' => ['passed' => false, 'failures' => $failures]]);

    eventPage('edit', $event)
        ->assertSee('Accessibility issues to fix before this can publish')
        ->assertSeeHtml('<ul style="list-style:disc;padding-left:1.25rem;color:#b91c1c"><li><strong>WCAG 2.4.4:</strong> Vague &lt;link&gt;</li><li><strong>WCAG 1.3.1:</strong> Bad heading</li></ul>');

    eventPage('edit', consoleEvent(['a11y_report' => ['passed' => true, 'failures' => []]]))
        ->assertDontSee('Accessibility issues to fix before this can publish');
    eventPage('create')->assertDontSee('Accessibility issues to fix before this can publish');
});

it('shows imported contact text until a contact name or email replaces it', function (array $attributes, bool $shown): void {
    /** @var array<string, mixed> $attributes */
    $page = eventPage('edit', consoleEvent($attributes));
    $label = 'Imported contact info (replaced by the fields above once filled in)';

    if ($shown) {
        $page->assertSee($label)->assertSeeHtml('<div style="color:#6b7280"><p>Call us</p></div>');
    } else {
        $page->assertDontSee($label);
    }
})->with([
    'only imported text' => [['contact_info' => '<p>Call us</p>'], true],
    'with a name' => [['contact_info' => '<p>Call us</p>', 'contact_name' => 'A'], false],
    'with an email' => [['contact_info' => '<p>Call us</p>', 'contact_email' => 'a@uams.edu'], false],
    'no imported text' => [[], false],
]);
