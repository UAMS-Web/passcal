<?php

/**
 * The linked-calendar screens: App\Filament\Resources\LinkedCalendars.
 */

declare(strict_types=1);

// cspell:ignore passcal heroicon Dont

use App\Filament\Resources\LinkedCalendars\LinkedCalendarResource;
use App\Models\Group;
use App\Models\LinkedCalendar;
use App\Services\Sync\CalendarSync;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    actingAsPanelAdmin();
});

/** @param  array<string, mixed>  $attributes */
function linkedFeed(array $attributes = []): LinkedCalendar
{
    $group = Group::firstOrCreate(['slug' => 'feeds'], ['name' => 'Feeds', 'timezone' => 'America/Chicago']);

    return LinkedCalendar::create(array_merge([
        'group_id' => $group->id, 'title' => 'Feed', 'provider' => 'ics', 'url' => 'https://feeds.test/a.ics',
    ], $attributes));
}

/** @return Testable<Component> */
function linkedPage(string $page, ?LinkedCalendar $record = null): Testable
{
    return Livewire::test(
        LinkedCalendarResource::getPages()[$page]->getPage(),
        $record instanceof LinkedCalendar ? ['record' => $record->id] : [],
    );
}

it('is called Linked calendars and has list, create and edit pages', function (): void {
    expect(array_keys(LinkedCalendarResource::getPages()))->toBe(['index', 'create', 'edit'])
        ->and(LinkedCalendarResource::getNavigationLabel())->toBe('Linked calendars')
        ->and(LinkedCalendarResource::getRecordTitle(linkedFeed()))->toBe('Feed')
        ->and(actionNames(headerActionsOf(linkedPage('index'))))->toBe(['CreateAction'])
        ->and(actionNames(headerActionsOf(linkedPage('edit', linkedFeed()))))->toBe(['DeleteAction']);
});

it('lists group, title, provider, whether active and when last refreshed', function (): void {
    $table = tableOf(linkedPage('index'));

    expect(tableShape($table))->toBe([
        'columns' => [
            'group.name' => 'Group: search sort',
            'title' => 'Title: search',
            'provider' => 'Provider: badge',
            'is_active' => 'Active: boolean',
            'last_refreshed_at' => 'Last refreshed: sort datetime',
        ],
        'filters' => ['group', 'provider', 'is_active'],
        'record' => ['Action', 'EditAction'],
        'toolbar' => ['BulkActionGroup' => ['DeleteBulkAction']],
    ])
        ->and(present($table->getColumn('last_refreshed_at'))->getPlaceholder())->toBe('Never')
        ->and(narrowTo($table->getFilter('group'), SelectFilter::class)->getSearchable())->toBeTrue()
        ->and(narrowTo($table->getFilter('group'), SelectFilter::class)->isPreloaded())->toBeTrue()
        ->and(narrowTo($table->getFilter('provider'), SelectFilter::class)->getOptions())->toBe(['ics' => 'ICS', 'microsoft_graph' => 'Microsoft 365'])
        ->and(present($table->getFilter('is_active'))->getLabel())->toBe('Active');
});

it('names each provider and colors Microsoft 365 apart', function (string $provider, string $label, string $color): void {
    $feed = linkedFeed(['provider' => $provider]);
    $page = linkedPage('index')->assertTableColumnFormattedStateSet('provider', $label, $feed);

    expect(narrowTo(tableOf($page)->getColumn('provider'), TextColumn::class)->getColor($provider))->toBe($color);
})->with([
    ['ics', 'ICS', 'gray'],
    ['microsoft_graph', 'Microsoft 365', 'info'],
    ['other', 'other', 'gray'],
]);

it('asks for a group, title and source, and for sync defaults', function (): void {
    $page = linkedPage('create')
        ->assertSee('Source')
        ->assertSee('Synced events are created in this group.')
        ->assertSee('Internal label for this feed.')
        ->assertSee('Public ICS/iCal URL. Leave blank for Microsoft 365 calendars (resolved via Graph).')
        ->assertSee('Inactive feeds are skipped by the hourly sync.')
        ->assertSee('Defaults for synced events')
        ->assertSee('Applied to every event created from this feed.')
        ->assertSee('Value')
        ->assertSee('Add default')
        ->assertDontSee('Sync status');
    $fields = schemaOf($page)->getFlatFields(withHidden: true);

    expect(formShape(schemaOf($page)))->toBe([
        'group_id' => 'Select Owned by group: required',
        'title' => 'TextInput Title: required',
        'provider' => "Select Provider: required default='ics'",
        'url' => 'TextInput Feed URL:',
        'is_active' => 'Toggle Is active: default=true',
        'defaults' => 'KeyValue Defaults: default='.var_export([], true),
    ])
        ->and(narrowTo($fields['group_id'], Select::class)->isSearchable())->toBeTrue()
        ->and(narrowTo($fields['group_id'], Select::class)->isPreloaded())->toBeTrue()
        ->and(narrowTo($fields['provider'], Select::class)->getOptions())->toBe(['ics' => 'ICS / iCal URL', 'microsoft_graph' => 'Microsoft 365 (Outlook)'])
        ->and(narrowTo($fields['defaults'], KeyValue::class)->getKeyLabel())->toBe('Setting')
        ->and(narrowTo($fields['url'], TextInput::class)->getMaxLength())->toBe(500)
        ->and(narrowTo($fields['url'], TextInput::class)->isUrl())->toBeTrue();
});

it('needs a feed URL for ICS and not for Microsoft 365', function (): void {
    $form = ['group_id' => linkedFeed()->group_id, 'title' => 'T', 'url' => null];

    linkedPage('create')->fillForm($form + ['provider' => 'ics'])->call('create')->assertHasFormErrors(['url']);
    linkedPage('create')->fillForm($form + ['provider' => 'microsoft_graph'])->call('create')->assertHasNoFormErrors();
    linkedPage('create')->fillForm(['url' => 'not a url'] + $form)->call('create')->assertHasFormErrors(['url']);
});

it('says when a saved calendar was last refreshed', function (): void {
    $this->travelTo('2027-03-01 12:00:00');

    linkedPage('edit', linkedFeed())->assertSee('Sync status')->assertSee('Last refreshed')->assertSee('Never');
    linkedPage('edit', linkedFeed(['last_refreshed_at' => '2027-03-01 10:00:00']))->assertSee('2 hours ago');
});

it('syncs a calendar on confirmation and reports the counts', function (): void {
    $feed = linkedFeed();
    $this->mock(CalendarSync::class)->shouldReceive('sync')->once()
        ->andReturn(['synced' => 4, 'published' => 3, 'queued' => 1, 'removed' => 2]);

    $page = linkedPage('index');
    $sync = singleActions(tableOf($page)->getRecordActions())[0];

    expect($sync->getName())->toBe('sync')
        ->and($sync->getLabel())->toBe('Sync now')
        ->and($sync->getIcon())->toBe('heroicon-o-arrow-path')
        ->and($sync->isConfirmationRequired())->toBeTrue()
        ->and($sync->getModalDescription())->toBe('Pull events from this feed now. Synced events still pass through the accessibility gate before publishing.');

    $page->callTableAction('sync', $feed);

    Notification::assertNotified(
        Notification::make()->title('Sync complete')->body("4 synced \u{2014} 3 published, 1 in a11y queue, 2 removed.")->success(),
    );
});

it('reports why a sync failed', function (): void {
    $feed = linkedFeed();
    $this->mock(CalendarSync::class)->shouldReceive('sync')->once()->andThrow(new RuntimeException('Feed unreachable'));

    linkedPage('index')->callTableAction('sync', $feed);

    Notification::assertNotified(Notification::make()->title('Sync failed')->body('Feed unreachable')->danger());
});
