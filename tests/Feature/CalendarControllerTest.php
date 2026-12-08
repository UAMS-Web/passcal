<?php

/**
 * The public calendar pages: App\Http\Controllers\CalendarController. The
 * tests read the data each page hands to its view.
 *
 * Accepted equivalent mutants, each annotated in the class:
 * - The month parameter's string cast: a missing month fails the parse either way.
 * - The month grid's loop bound: the cursor never equals the last instant.
 * - The event id's integer cast: the database compares the digits the same.
 */

declare(strict_types=1);

// cspell:ignore Cardiology

use App\Models\Event;
use App\Models\EventInstance;
use App\Models\EventType;
use App\Models\Group;
use Illuminate\Support\Collection;
use Illuminate\View\View;

beforeEach(function (): void {
    $this->travelTo('2027-03-15 12:00:00');
});

/**
 * @param  array<string, mixed>  $attributes
 * @param  array<string, mixed>  $instance
 */
function calEvent(string $title, array $attributes = [], array $instance = [], string $group = 'cal'): Event
{
    $owner = Group::firstOrCreate(['slug' => $group], ['name' => ucfirst($group), 'timezone' => 'America/Chicago']);
    $start = $attributes['starts_at'] ?? now()->addDays(2)->setTime(18, 0);
    unset($attributes['starts_at']);

    $event = Event::create(array_merge([
        'group_id' => $owner->id, 'title' => $title, 'status' => 'published', 'visibility' => 'public',
        'starts_at' => $start, 'timezone' => 'America/Chicago', 'recurrence' => 'none',
    ], $attributes));
    $event->instances()->create(array_merge(['starts_at' => $event->starts_at], $instance));

    return $event;
}

/** @return list<string> the titles on the listing, in order */
/**
 * @param  Collection<array-key, mixed>  $days  the view's instances, grouped by day
 * @return array<int, string>
 */
function calTitles(Collection $days): array
{
    return $days->flatten(1)->map(fn ($instance): string => narrowTo($instance, EventInstance::class)->event->title)->values()->all();
}

/** The event of the first instance in a view's grouped instances. */
function calFirstEvent(mixed $days): Event
{
    return narrowTo(narrowTo(narrowTo($days, Collection::class)->flatten(1)->first(), EventInstance::class)->event, Event::class);
}

/**
 * Which of the relations are already loaded when the view is about to render, before it can load any itself.
 *
 * @param  list<string>  $relations
 * @param  callable(array<string, mixed>): ?Event  $pick  finds the event in the view data
 * @return array<string, bool>
 */
function calLoadedOnRender(string $view, array $relations, callable $pick, string $path): array
{
    $loaded = [];
    view()->composer($view, function (View $composing) use (&$loaded, $relations, $pick): void {
        /** @var array<string, mixed> $data */
        $data = $composing->getData();
        $event = present($pick($data));
        $loaded = collect($relations)->mapWithKeys(fn (string $relation): array => [$relation => $event->relationLoaded($relation)])->all();
    });

    test()->get($path)->assertOk();

    return $loaded;
}

it('lists upcoming public events by day, soonest first, leaving out the past', function (): void {
    calEvent('Later', ['starts_at' => now()->addDays(4)->setTime(9, 0)]);
    calEvent('Sooner', ['starts_at' => now()->addDay()->setTime(9, 0)]);
    calEvent('Earlier today', ['starts_at' => now()->subDays(3)]);

    $response = $this->get('/')->assertOk()->assertViewIs('calendar.index');

    expect(calTitles(viewCollection($response, 'days')))->toBe(['Sooner', 'Later'])
        ->and(viewCollection($response, 'days')->keys()->all())->toBe(['2027-03-16', '2027-03-19'])
        ->and($response->viewData('group'))->toBeNull();
});

it('starts the listing at the date asked for', function (): void {
    calEvent('Next week', ['starts_at' => now()->addDays(5)->setTime(9, 0)]);

    expect(calTitles(viewCollection($this->get('/?from=2027-03-18'), 'days')))->toBe(['Next week'])
        ->and(calTitles(viewCollection($this->get('/?from=2027-03-25'), 'days')))->toBe([]);
});

it('lists only published events open to everyone', function (): void {
    calEvent('Shown');
    calEvent('Draft', ['status' => 'draft']);
    calEvent('Pending', ['status' => 'pending']);
    calEvent('Signed in only', ['visibility' => 'sso']);

    expect(calTitles(viewCollection($this->get('/'), 'days')))->toBe(['Shown']);
});

it('lists a group on its own page', function (): void {
    $mine = calEvent('Ours', group: 'mine');
    calEvent('Theirs', group: 'other');

    $response = $this->get('/mine')->assertOk()->assertViewIs('calendar.index');

    expect(calTitles(viewCollection($response, 'days')))->toBe(['Ours'])
        ->and(viewModel($response, 'group', Group::class)->is($mine->group))->toBeTrue();
});

it('narrows the listing by type, audience and a word in the title', function (string $query, array $titles): void {
    $lecture = EventType::create(['title' => 'Lecture', 'dimension' => 'type']);
    $staff = EventType::create(['title' => 'Staff', 'dimension' => 'audience']);
    calEvent('Cardiology grand rounds', ['starts_at' => now()->addDay()->setTime(8, 0)])->types()->attach([$lecture->id, $staff->id]);
    calEvent('Open house', ['starts_at' => now()->addDays(2)->setTime(8, 0)]);

    expect(calTitles(viewCollection($this->get('/?'.$query), 'days')))->toBe($titles);
})->with([
    'a type' => ['type=Lecture', ['Cardiology grand rounds']],
    'a type that no event has' => ['type=Staff', []],
    'an audience' => ['audience=Staff', ['Cardiology grand rounds']],
    'an audience that no event has' => ['audience=Lecture', []],
    'a word in the title' => ['q=rounds', ['Cardiology grand rounds']],
    'no filter' => ['', ['Cardiology grand rounds', 'Open house']],
]);

it('lists the first 100 instances', function (): void {
    $event = calEvent('Daily');
    foreach (range(1, 100) as $day) {
        $event->instances()->create(['starts_at' => now()->addDays(2 + $day)]);
    }

    expect(viewCollection($this->get('/'), 'days')->flatten(1))->toHaveCount(100);
});

it('hands the page the lists to filter by, leaving out excluded groups', function (): void {
    calEvent('Shown');
    Group::create(['slug' => 'hidden', 'name' => 'Aardvark', 'timezone' => 'America/Chicago', 'is_excluded' => true]);
    EventType::create(['title' => 'Zebra talk', 'dimension' => 'type']);
    EventType::create(['title' => 'Alpha talk', 'dimension' => 'type']);
    EventType::create(['title' => 'Beta crowd', 'dimension' => 'audience']);

    $response = $this->get('/');

    expect(viewCollection($response, 'groups')->pluck('name')->all())->toBe(['Cal'])
        ->and(viewCollection($response, 'types')->pluck('title')->all())->toBe(['Alpha talk', 'Zebra talk'])
        ->and(viewCollection($response, 'audiences')->pluck('title')->all())->toBe(['Beta crowd']);
});

it('loads what the listing shows with the events', function (): void {
    calEvent('Shown');

    expect(calLoadedOnRender('calendar.index', ['group', 'place', 'types', 'images'], fn (array $data): Event => calFirstEvent($data['days']), '/'))
        ->toBe(['group' => true, 'place' => true, 'types' => true, 'images' => true]);
});

it('shows the month named in the query when it is not the current month', function (): void {
    $response = $this->get('/?view=month&month=2027-05')->assertOk()->assertViewIs('calendar.month');

    expect(narrowTo($response->viewData('month'), DateTimeInterface::class)->format('Y-m-d'))->toBe('2027-05-01');
});

it('shows a Sunday-first month grid with the events in it', function (): void {
    calEvent('In March', ['starts_at' => '2027-03-10 18:00:00']);
    calEvent('In May', ['starts_at' => '2027-05-10 18:00:00']);
    calEvent('Draft', ['starts_at' => '2027-03-11 18:00:00', 'status' => 'draft']);
    calEvent('Not public', ['starts_at' => '2027-03-12 18:00:00', 'visibility' => 'sso']);

    $response = $this->get('/?view=month&month=2027-03')->assertOk()->assertViewIs('calendar.month');
    /** @var list<list<DateTimeInterface>> $weeks */
    $weeks = $response->viewData('weeks');

    expect(narrowTo($response->viewData('month'), DateTimeInterface::class)->format('Y-m-d'))->toBe('2027-03-01')
        ->and($weeks)->toHaveCount(5)
        ->and(array_unique(array_map(count(...), $weeks)))->toBe([7])
        ->and($weeks[0][0]->format('Y-m-d l'))->toBe('2027-02-28 Sunday')
        ->and($weeks[count($weeks) - 1][6]->format('Y-m-d l'))->toBe('2027-04-03 Saturday')
        ->and(viewCollection($response, 'byDay')->keys()->all())->toBe(['2027-03-10'])
        ->and($response->viewData('group'))->toBeNull();
});

it('loads the group of each event in the month grid', function (): void {
    calEvent('In March', ['starts_at' => '2027-03-10 18:00:00']);

    expect(calLoadedOnRender('calendar.month', ['group'], fn (array $data): Event => calFirstEvent($data['byDay']), '/?view=month&month=2027-03'))
        ->toBe(['group' => true]);
});

it('shows the month for a group on its own page', function (): void {
    calEvent('Ours', ['starts_at' => '2027-03-10 18:00:00'], group: 'mine');
    calEvent('Theirs', ['starts_at' => '2027-03-10 19:00:00'], group: 'other');

    $response = $this->get('/mine?view=month&month=2027-03')->assertViewIs('calendar.month');

    expect(viewCollection($response, 'byDay')->flatten(1)->map(fn ($i): string => narrowTo($i, EventInstance::class)->event->title)->all())->toBe(['Ours'])
        ->and(viewModel($response, 'group', Group::class)->slug)->toBe('mine');
});

it('falls back to this month when the month asked for is missing or not a month', function (string $query): void {
    $response = $this->get('/?view=month'.$query)->assertOk()->assertViewIs('calendar.month');

    expect(narrowTo($response->viewData('month'), DateTimeInterface::class)->format('Y-m-d'))->toBe('2027-03-01');
})->with([
    'missing' => [''],
    'not a month' => ['&month=soon'],
]);

it('shows an event by its LiveWhale instance id, event id or own id', function (string $path, string $title): void {
    calEvent('By instance', instance: ['lw_id' => 500]);
    calEvent('By event', ['lw_id' => 700]);
    $byId = calEvent('By id');

    $path = str_replace(['{id}'], [(string) $byId->id], $path);

    $this->get('/cal/event/'.$path)->assertOk()->assertViewIs('calendar.event')
        ->assertViewHas('event', fn (Event $event): bool => $event->title === $title);
})->with([
    'an instance id' => ['500-by-instance', 'By instance'],
    'an event id from LiveWhale' => ['700', 'By event'],
    'its own id' => ['{id}-by-id', 'By id'],
]);

it('answers not found for an event that does not exist or is not public', function (array $attributes): void {
    /** @var array<string, mixed> $attributes */
    $event = calEvent('Hidden', $attributes);

    $this->get('/cal/event/'.$event->id)->assertNotFound();
})->with([
    'a draft' => [['status' => 'draft']],
    'pending review' => [['status' => 'pending']],
    'signed in only' => [['visibility' => 'sso']],
]);

it('answers not found for an id that matches nothing', function (): void {
    Group::create(['slug' => 'cal', 'name' => 'Cal', 'timezone' => 'America/Chicago']);

    $this->get('/cal/event/99999')->assertNotFound();
});

it('shows the next 12 upcoming occurrences and the first as the one in view', function (): void {
    $event = calEvent('Weekly', ['starts_at' => now()->subDays(10)]);
    foreach (range(1, 13) as $week) {
        $event->instances()->create(['starts_at' => now()->addWeeks($week)]);
    }

    $response = $this->get('/cal/event/'.$event->id)->assertOk();
    $upcoming = viewCollection($response, 'upcoming');

    $first = narrowTo($upcoming->first(), EventInstance::class);
    $last = narrowTo($upcoming->last(), EventInstance::class);

    expect($upcoming)->toHaveCount(12)
        ->and($first->starts_at->toDateString())->toBe('2027-03-22')
        ->and($last->starts_at->toDateString())->toBe('2027-06-07')
        ->and(viewModel($response, 'instance', EventInstance::class)->is($first))->toBeTrue();
});

it('shows the occurrence the link names, and otherwise the latest past one when none is coming', function (): void {
    $event = calEvent('Done', ['starts_at' => now()->subDays(10)], ['lw_id' => 900]);
    $latest = $event->instances()->create(['starts_at' => now()->subDays(2)]);

    $named = viewModel($this->get('/cal/event/900'), 'instance', EventInstance::class);
    $past = viewModel($this->get('/cal/event/'.$event->id), 'instance', EventInstance::class);

    expect($named->lw_id)->toBe(900)
        ->and($past->is($latest))->toBeTrue()
        ->and($this->get('/cal/event/'.$event->id)->viewData('upcoming'))->toHaveCount(0);
});

it('loads what the event page shows with the event', function (): void {
    $event = calEvent('Loaded');

    expect(calLoadedOnRender('calendar.event', ['group', 'place', 'tags', 'types', 'images'], fn (array $data): Event => narrowTo($data['event'], Event::class), '/cal/event/'.$event->id))
        ->toBe(['group' => true, 'place' => true, 'tags' => true, 'types' => true, 'images' => true]);
});
