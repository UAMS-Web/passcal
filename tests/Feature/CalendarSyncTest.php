<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\Group;
use App\Models\LinkedCalendar;
use App\Services\Sync\CalendarSync;
use App\Services\Sync\ExternalEvent;
use App\Services\Sync\Providers\IcsProvider;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Turning fetched events into PassCal events: App\Services\Sync\CalendarSync,
 * with the provider replaced.
 */
/** @param  array<string, mixed>  $attrs */
function syncCalendar(array $attrs = []): LinkedCalendar
{
    $group = Group::firstOrCreate(['slug' => 'g'], ['name' => 'G', 'timezone' => 'America/Chicago']);

    return LinkedCalendar::create(array_merge(['group_id' => $group->id, 'title' => 'Feed'], $attrs));
}

/**
 * @param  list<array{0: string, 1: ?string, 2?: bool}>  $times  UTC start, end, canceled
 * @param  array<string, mixed>  $attrs
 */
function external(string $uid, array $times = [['2027-01-05 18:00', '2027-01-05 19:00']], array $attrs = []): ExternalEvent
{
    /** @var array{uid: string, title: string, descriptionHtml: ?string, location: ?string, url: ?string, allDay: bool, timezone: string, occurrences: list<array{start: CarbonImmutable, end: ?CarbonImmutable, canceled: bool}>} $args */
    $args = array_merge([
        'uid' => $uid, 'title' => "Title {$uid}", 'descriptionHtml' => '<p>D</p>', 'location' => 'Room',
        'url' => 'https://uams.edu/e', 'allDay' => false, 'timezone' => 'America/Chicago',
        'occurrences' => array_map(fn (array $t): array => [
            'start' => CarbonImmutable::parse($t[0], 'UTC'),
            'end' => $t[1] === null ? null : CarbonImmutable::parse($t[1], 'UTC'),
            'canceled' => $t[2] ?? false,
        ], $times),
    ], $attrs);

    return new ExternalEvent(...$args);
}

/** @return array{synced: int, published: int, queued: int, removed: int} */
function runSync(LinkedCalendar $calendar, ExternalEvent ...$events): array
{
    $provider = Mockery::mock(IcsProvider::class);
    $provider->shouldReceive('fetch')->andReturn($events);
    app()->instance(IcsProvider::class, $provider);

    return app(CalendarSync::class)->sync($calendar);
}

it('asks for one month back and thirteen ahead', function (): void {
    $this->travelTo('2027-03-15 12:00:00');
    $window = [];
    $provider = Mockery::mock(IcsProvider::class);
    $provider->shouldReceive('fetch')->andReturnUsing(function (LinkedCalendar $calendar, CarbonInterface $from, CarbonInterface $until) use (&$window): array {
        $window = [(string) $from, (string) $until];

        return [];
    });
    app()->instance(IcsProvider::class, $provider);

    app(CalendarSync::class)->sync(syncCalendar());

    expect($window)->toBe(['2027-02-15 12:00:00', '2028-04-15 12:00:00']);
});

it('skips an event with no occurrences and carries on', function (): void {
    $stats = runSync(syncCalendar(), external('none', []), external('one'));

    expect($stats)->toBe(['synced' => 1, 'published' => 1, 'queued' => 0, 'removed' => 0])
        ->and(Event::pluck('external_uid')->all())->toBe(['one']);
});

// The timezone is not the column default, so the stored one has to come from the feed.
it('stores a single event with every field from the feed', function (): void {
    $this->travelTo('2027-01-01 00:00:00');
    $calendar = syncCalendar();

    runSync($calendar, external('a', attrs: [
        'allDay' => true, 'timezone' => 'America/Denver', 'onlineUrl' => 'https://uams.edu/j',
    ]));
    $event = Event::sole();

    expect($event->only([
        'linked_calendar_id', 'external_uid', 'group_id', 'title', 'description', 'url', 'visibility',
        'timezone', 'is_all_day', 'recurrence', 'rdates', 'location_text', 'is_online', 'online_url',
        'a11y_status', 'status',
    ]))->toBe([
        'linked_calendar_id' => $calendar->id, 'external_uid' => 'a', 'group_id' => $calendar->group_id,
        'title' => 'Title a', 'description' => '<p>D</p>', 'url' => 'https://uams.edu/e', 'visibility' => 'public',
        'timezone' => 'America/Denver', 'is_all_day' => true, 'recurrence' => 'none', 'rdates' => null,
        'location_text' => 'Room', 'is_online' => true, 'online_url' => 'https://uams.edu/j',
        'a11y_status' => 'passed', 'status' => 'published',
    ])
        ->and((string) $event->starts_at)->toBe('2027-01-05 18:00:00')
        ->and((string) $event->ends_at)->toBe('2027-01-05 19:00:00')
        ->and(present($event->a11y_report)['passed'])->toBeTrue()
        ->and((string) stored($calendar)->last_refreshed_at)->toBe('2027-01-01 00:00:00');
});

it('stores a series as local dates, anchored on the earliest', function (): void {
    runSync(syncCalendar(['defaults' => ['visibility' => 'sso']]), external('s', [
        ['2027-01-12 18:00', null, true],
        ['2027-01-05 18:00', '2027-01-05 19:00'],
    ]));
    $event = Event::sole();

    expect($event->visibility)->toBe('sso')
        ->and($event->recurrence)->toBe('rdate')
        ->and((string) $event->starts_at)->toBe('2027-01-05 18:00:00')
        ->and($event->rdates)->toEqual([
            ['start' => '2027-01-12 12:00:00', 'end' => null],
            ['start' => '2027-01-05 12:00:00', 'end' => '2027-01-05 13:00:00'],
        ])
        ->and($event->instances()->orderBy('starts_at')->get()->map(fn ($i): array => [
            (string) $i->starts_at, (string) $i->ends_at, (bool) $i->is_canceled,
        ])->all())->toBe([
            ['2027-01-05 18:00:00', '2027-01-05 19:00:00', false],
            ['2027-01-12 18:00:00', '', true],
        ]);
});

it('updates its own copy on a later run and leaves another calendar alone', function (): void {
    $first = syncCalendar();
    $second = syncCalendar(['title' => 'Other']);
    runSync($first, external('a'));
    runSync($second, external('a'));

    runSync($second, external('a', attrs: ['title' => 'Renamed']));

    expect(Event::orderBy('id')->pluck('title')->all())->toBe(['Title a', 'Renamed'])
        ->and(Event::where('title', 'Renamed')->sole()->instances)->toHaveCount(1);
});

it('queues a failing event and hides one that left the feed once', function (): void {
    $calendar = syncCalendar();
    runSync($calendar, external('gone'));

    $stats = runSync($calendar, external('bad', attrs: ['descriptionHtml' => '<img src="https://uams.edu/i">']));

    expect($stats)->toBe(['synced' => 1, 'published' => 0, 'queued' => 1, 'removed' => 1])
        ->and(Event::where('external_uid', 'bad')->sole()->status)->toBe('pending')
        ->and(Event::where('external_uid', 'gone')->sole()->status)->toBe('hidden')
        ->and(runSync($calendar)['removed'])->toBe(1)
        ->and(runSync($calendar)['removed'])->toBe(0);
});
