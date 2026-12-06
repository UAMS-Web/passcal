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
use Filament\Notifications\Notification;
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
        ->and(actionNames(linkedPage('index')->instance()->getCachedHeaderActions()))->toBe(['CreateAction'])
        ->and(actionNames(linkedPage('edit', linkedFeed())->instance()->getCachedHeaderActions()))->toBe(['DeleteAction']);
});

it('lists group, title, provider, whether active and when last refreshed', function (): void {
    $table = linkedPage('index')->instance()->getTable();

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
        ->and($table->getColumn('last_refreshed_at')->getPlaceholder())->toBe('Never')
        ->and($table->getFilter('group')->getSearchable())->toBeTrue()
        ->and($table->getFilter('group')->isPreloaded())->toBeTrue()
        ->and($table->getFilter('provider')->getOptions())->toBe(['ics' => 'ICS', 'microsoft_graph' => 'Microsoft 365'])
        ->and($table->getFilter('is_active')->getLabel())->toBe('Active');
});

it('names each provider and colors Microsoft 365 apart', function (string $provider, string $label, string $color): void {
    $feed = linkedFeed(['provider' => $provider]);
    $page = linkedPage('index')->assertTableColumnFormattedStateSet('provider', $label, $feed);

    expect($page->instance()->getTable()->getColumn('provider')->getColor($provider))->toBe($color);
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
    $fields = $page->instance()->form->getFlatFields(withHidden: true);

    expect(formShape($page->instance()->form))->toBe([
        'group_id' => 'Select Owned by group: required',
        'title' => 'TextInput Title: required',
        'provider' => "Select Provider: required default='ics'",
        'url' => 'TextInput Feed URL:',
        'is_active' => 'Toggle Is active: default=true',
        'defaults' => 'KeyValue Defaults: default='.var_export([], true),
    ])
        ->and($fields['group_id']->isSearchable())->toBeTrue()
        ->and($fields['group_id']->isPreloaded())->toBeTrue()
        ->and($fields['provider']->getOptions())->toBe(['ics' => 'ICS / iCal URL', 'microsoft_graph' => 'Microsoft 365 (Outlook)'])
        ->and($fields['defaults']->getKeyLabel())->toBe('Setting')
        ->and($fields['url']->getMaxLength())->toBe(500)
        ->and($fields['url']->isUrl())->toBeTrue();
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
    $sync = $page->instance()->getTable()->getRecordActions()[0];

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
