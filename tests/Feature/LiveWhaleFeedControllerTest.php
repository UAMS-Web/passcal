<?php

/**
 * The LiveWhale-compatible feeds: App\Http\Controllers\LiveWhaleFeedController.
 *
 * Accepted equivalent mutants, each annotated in the class:
 * - The default for the filters of the iCal, JSON and RSS routes: one segment adds no filter.
 * - The digits of the v2 response time: it is the elapsed time, which a test cannot fix.
 */

declare(strict_types=1);

// cspell:ignore livewhale lwid Ical VCALENDAR PRODID VEVENT passcal DTSTAMP DTSTART DTEND multibyte

use App\Http\Controllers\LiveWhaleFeedController;
use App\Models\Event;
use App\Models\Group;
use App\Models\Tag;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

beforeEach(function (): void {
    $this->travelTo('2027-03-15 12:00:00');
});

/**
 * @param  array<string, mixed>  $attributes
 * @param  array<string, mixed>  $instance
 * @param  list<string>  $tags
 */
function lwEvent(string $title, array $attributes = [], array $instance = [], array $tags = [], string $group = 'feed'): Event
{
    $owner = Group::firstOrCreate(['slug' => $group], ['name' => ucfirst($group), 'timezone' => 'America/Chicago']);
    $start = $attributes['starts_at'] ?? '2027-03-20 15:30:00';
    unset($attributes['starts_at']);

    $event = Event::create(array_merge([
        'group_id' => $owner->id, 'title' => $title, 'status' => 'published', 'visibility' => 'public',
        'starts_at' => $start, 'timezone' => 'America/Chicago', 'recurrence' => 'none',
    ], $attributes));
    $event->instances()->create(array_merge(['starts_at' => $event->starts_at], $instance));

    foreach ($tags as $tag) {
        $event->tags()->attach(Tag::firstOrCreate(['title' => $tag])->id);
    }

    return $event;
}

/** @return list<string> the lines of the calendar body */
function lwIcalLines(string $path = '/live/ical/events'): array
{
    $body = (string) test()->get($path)->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=UTF-8')->getContent();

    expect($body)->toEndWith("\r\n");

    return explode("\r\n", substr($body, 0, -2));
}

/** @return list<string> the SUMMARY line and the lines that continue it */
function lwSummaryLines(): array
{
    $lines = lwIcalLines();
    $start = array_find_key($lines, fn (string $line): bool => str_starts_with($line, 'SUMMARY:'))
        ?? throw new UnexpectedValueException('The calendar has no SUMMARY line.');
    $summary = [$lines[$start]];

    for ($i = $start + 1; str_starts_with($lines[$i], ' '); $i++) {
        $summary[] = $lines[$i];
    }

    return $summary;
}

it('wraps the events in a published calendar', function (): void {
    expect(lwIcalLines())->toBe(['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//PassCal//EN', 'METHOD:PUBLISH', 'END:VCALENDAR']);
});

it('writes a timed event with every field it has', function (): void {
    $event = lwEvent(
        'Tea, cake; and a \\ talk',
        ['location_text' => 'Room 1, Bldg;2', 'description' => '<p>Hello, <b>world</b></p>', 'ends_at' => '2027-03-20 17:00:00'],
        ['ends_at' => '2027-03-20 17:00:00'],
        ['x', 'y'],
    );
    $id = $event->instances()->firstOrFail()->id;
    $url = url('/feed/event/'.$event->id.'-tea-cake-and-a-talk');

    expect(lwIcalLines())->toBe([
        'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//PassCal//EN', 'METHOD:PUBLISH',
        'BEGIN:VEVENT',
        'UID:pc-'.$id.'@passcal',
        'DTSTAMP:20270315T120000Z',
        'DTSTART:20270320T153000Z',
        'DTEND:20270320T170000Z',
        'SUMMARY:Tea\\, cake\; and a \\\\ talk',
        'LOCATION:Room 1\\, Bldg\;2',
        'DESCRIPTION:Hello\\, world',
        'X-LIVEWHALE-SUMMARY:<p>Hello\\, <b>world</b></p>',
        'URL:'.$url,
        'X-LIVEWHALE-TYPE:events',
        'X-LIVEWHALE-ID:'.$id,
        'X-LIVEWHALE-TIMEZONE:America/Chicago',
        'X-LIVEWHALE-TAGS:x|y',
        'END:VEVENT',
        'END:VCALENDAR',
    ]);
});

it('names an event by its LiveWhale id when it has one', function (): void {
    lwEvent('Imported', instance: ['lw_id' => 4321]);

    $lines = lwIcalLines();

    expect($lines)->toContain('UID:4321@passcal')->toContain('X-LIVEWHALE-ID:4321');
});

it('leaves out what an event does not have', function (): void {
    lwEvent('Bare');

    $lines = lwIcalLines();
    $kinds = array_map(fn (string $line): string => (string) strstr($line, ':', true), $lines);

    expect($kinds)->not->toContain('DTEND')->not->toContain('LOCATION')->not->toContain('DESCRIPTION')
        ->not->toContain('X-LIVEWHALE-SUMMARY')->not->toContain('X-LIVEWHALE-TAGS')->not->toContain('STATUS');
});

it('writes an all-day event as a date in its own time zone, with no end', function (): void {
    lwEvent('All day', ['is_all_day' => true, 'starts_at' => '2027-03-21 03:00:00', 'ends_at' => '2027-03-21 20:00:00'], ['ends_at' => '2027-03-21 20:00:00']);

    $lines = lwIcalLines();
    $kinds = array_map(fn (string $line): string => (string) strstr($line, ':', true), $lines);

    expect($lines)->toContain('DTSTART;VALUE=DATE:20270320')
        ->and($kinds)->not->toContain('DTSTART')->not->toContain('DTEND');
});

it('marks a cancelled event or occurrence, and no other', function (): void {
    lwEvent('Event cancelled', ['is_canceled' => true]);
    lwEvent('Occurrence cancelled', instance: ['is_canceled' => true]);
    lwEvent('Going ahead');

    $lines = lwIcalLines();
    $statuses = collect($lines)->keys()->filter(fn (int $i): bool => $lines[$i] === 'STATUS:CANCELLED')
        ->map(fn (int $i): string => present(collect(array_slice($lines, 0, $i))->last(fn (string $l): bool => str_starts_with($l, 'SUMMARY:'))))
        ->values()->all();

    expect($statuses)->toBe(['SUMMARY:Event cancelled', 'SUMMARY:Occurrence cancelled']);
});

it('drops carriage returns and writes a line break as a backslash and n', function (): void {
    lwEvent("One\r\nTwo");

    expect(lwIcalLines())->toContain('SUMMARY:One\\nTwo');
});

it('folds lines over 75 octets and no shorter ones', function (int $length, array $widths): void {
    lwEvent(str_repeat('a', $length - strlen('SUMMARY:')));

    $summary = lwSummaryLines();

    expect(array_map(strlen(...), $summary))->toBe($widths)
        ->and(implode('', array_map(fn (string $line, int $i): string => $i === 0 ? $line : substr($line, 1), $summary, array_keys($summary))))
        ->toBe('SUMMARY:'.str_repeat('a', $length - 8));
})->with([
    'a line of exactly 75' => [75, [75]],
    'a line of 76' => [76, [75, 2]],
    'a line of 161' => [161, [75, 75, 13]],
    'a line of 149' => [149, [75, 75]],
]);

it('folds without splitting a multibyte character', function (): void {
    lwEvent(str_repeat("\u{e9}", 80));

    $lines = lwSummaryLines();

    expect(collect($lines)->every(fn (string $line): bool => mb_check_encoding($line, 'UTF-8') && strlen($line) <= 75))->toBeTrue()
        ->and(count($lines))->toBeGreaterThan(2)
        ->and(substr(implode('', array_map(fn (string $line, int $i): string => $i === 0 ? $line : substr($line, 1), $lines, array_keys($lines))), 8))
        ->toBe(str_repeat("\u{e9}", 80));
});

it('writes the JSON feed for any site', function (): void {
    lwEvent('Seen');

    $this->get('/live/json/events')->assertOk()->assertHeader('Access-Control-Allow-Origin', '*')
        ->assertJsonCount(1)->assertJsonPath('0.title', 'Seen');
});

it('lists the 15 soonest events in the RSS feed', function (): void {
    foreach (range(1, 16) as $day) {
        lwEvent('Event '.$day, ['starts_at' => now()->addDays($day)->setTime(15, 0)]);
    }

    $xml = (string) $this->get('/live/rss/events')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')->getContent();

    expect(substr_count($xml, '<item>'))->toBe(15)->and($xml)->toContain('Event 15')->not->toContain('Event 16');
});

it('writes an RSS item with the LiveWhale fields', function (): void {
    config(['app.name' => 'PassCal & Co']);
    lwEvent('Tea & cake', ['description' => '<p>Come <b>along</b> & eat</p>', 'is_all_day' => true], ['lw_id' => 77]);
    $url = e(url('/feed/event/77-tea-cake'));

    $xml = $this->get('/live/rss/events')->getContent();

    expect($xml)->toBe(
        '<?xml version="1.0" encoding="UTF-8"?>'
        .'<rss version="2.0" xmlns:livewhale="http://www.livewhale.com/rss-module">'
        .'<channel><title>PassCal &amp; Co Events</title><link>'.e(url('/')).'</link>'
        .'<description>Upcoming events</description><generator>PassCal</generator>'
        .'<item><title>Tea &amp; cake</title><link>'.$url.'</link><guid isPermaLink="false">77</guid>'
        .'<pubDate>Sat, 20 Mar 2027 15:30:00 +0000</pubDate>'
        .'<description>Come along &amp; eat</description>'
        .'<livewhale:type>events</livewhale:type><livewhale:id>77</livewhale:id>'
        .'<livewhale:timezone>America/Chicago</livewhale:timezone><livewhale:all_day>1</livewhale:all_day></item>'
        .'</channel></rss>',
    );
});

it('writes an RSS item for an event with no description, id or all-day flag', function (): void {
    lwEvent('Plain');
    $id = Event::sole()->instances()->firstOrFail()->id;

    $xml = $this->get('/live/rss/events')->getContent();

    expect($xml)->toContain('<guid isPermaLink="false">pc-'.$id.'</guid>')
        ->toContain('<description></description>')
        ->toContain('<livewhale:id>'.$id.'</livewhale:id>')
        ->toContain('<livewhale:all_day></livewhale:all_day>');
});

it('answers not found for a feed format it does not write', function (): void {
    expect(fn () => app(LiveWhaleFeedController::class)->events('xml'))->toThrow(NotFoundHttpException::class);
});

it('serves the v2 envelope with the fields asked for, trimmed and without blanks', function (): void {
    lwEvent('Seen');

    /** @var array<string, mixed> $meta */
    $meta = $this->get('/live/json/v2/events/response_fields/title%2C%20%2C%2Curl%20%2C')
        ->assertOk()->assertHeader('Access-Control-Allow-Origin', '*')->json('meta');

    expect($meta['response_fields'])->toBe(['title', 'url'])
        ->and($meta['type'])->toBe('events')
        ->and($meta['total_results'])->toBe(1)
        ->and($meta['per_page'])->toBe(100)
        ->and($meta['page'])->toBe(1)
        ->and($meta['total_pages'])->toBe(1)
        ->and($meta['response_time'])->toBeNumeric()->toBeGreaterThanOrEqual(0)->toBeLessThan(5);
});

it('serves no response fields unless they are asked for', function (): void {
    lwEvent('Seen');

    expect($this->get('/live/json/v2/events')->json('meta.response_fields'))->toBe([]);
});

it('pages the v2 feed and links to the pages', function (int $events, int $perPage, int $page, int $pages, array $titles): void {
    foreach (range(1, $events) as $n) {
        lwEvent('Event '.$n, ['starts_at' => now()->addDays($n)->setTime(15, 0)]);
    }

    /** @var array{meta: array<string, mixed>, data: list<array<string, mixed>>, links: array<string, mixed>} $json */
    $json = $this->get('/live/json/v2/events/max/'.$perPage.($page > 1 ? '?page='.$page : ''))->assertOk()->json();
    $base = url('/live/json/v2/events/max/'.$perPage);

    expect($json['meta']['total_results'])->toBe($events)
        ->and($json['meta']['per_page'])->toBe($perPage)
        ->and($json['meta']['page'])->toBe($page)
        ->and($json['meta']['total_pages'])->toBe($pages)
        ->and(array_column($json['data'], 'title'))->toBe($titles)
        ->and($json['links'])->toBe([
            'self' => $base.($page > 1 ? '?page='.$page : ''),
            'first' => $pages > 1 ? $base : null,
            'prev' => $page > 1 ? $base.($page > 2 ? '?page='.($page - 1) : '') : null,
            'next' => $page < $pages ? $base.'?page='.($page + 1) : null,
            'last' => $pages > 1 ? $base.'?page='.$pages : null,
        ]);
})->with([
    'one page' => [2, 5, 1, 1, ['Event 1', 'Event 2']],
    'the first of three' => [5, 2, 1, 3, ['Event 1', 'Event 2']],
    'the middle of three' => [5, 2, 2, 3, ['Event 3', 'Event 4']],
    'the last of three' => [5, 2, 3, 3, ['Event 5']],
    'the first of two, with a short last page' => [4, 3, 1, 2, ['Event 1', 'Event 2', 'Event 3']],
    'the second of four' => [7, 2, 2, 4, ['Event 3', 'Event 4']],
]);

it('reads a page before the first, or that is not a number, as the first', function (string $page): void {
    lwEvent('Seen');

    $this->get('/live/json/v2/events?page='.$page)->assertOk()->assertJsonPath('meta.page', 1)->assertJsonPath('data.0.title', 'Seen');
})->with(['0', '-4', 'abc']);

it('reports one empty page when nothing matches, and nothing past the last page', function (): void {
    lwEvent('Seen');

    $this->get('/live/json/v2/events/group/Nobody')->assertJsonPath('meta.total_results', 0)->assertJsonPath('meta.total_pages', 1)
        ->assertJsonPath('links.first', null)->assertJsonPath('links.last', null)->assertJsonPath('data', []);
    $this->get('/live/json/v2/events?page=9')->assertJsonPath('meta.page', 9)->assertJsonPath('data', []);
});

it('links the pages of the v2 feed without any filter', function (): void {
    $event = lwEvent('Event 0');
    foreach (range(1, 100) as $n) {
        $event->instances()->create(['starts_at' => now()->addDays($n)]);
    }

    $links = $this->get('/live/json/v2/events?page=2')->assertJsonPath('meta.total_pages', 2)->json('links');

    expect($links)->toBe([
        'self' => url('/live/json/v2/events?page=2'),
        'first' => url('/live/json/v2/events'),
        'prev' => url('/live/json/v2/events'),
        'next' => null,
        'last' => url('/live/json/v2/events?page=2'),
    ]);
});

it('keeps the filters in the page links', function (): void {
    foreach (range(1, 3) as $n) {
        lwEvent('Event '.$n, ['starts_at' => now()->addDays($n)->setTime(15, 0)]);
    }

    /** @var array<string, mixed> $links */
    $links = $this->get('/live/json/v2/events/group/Feed/max/2')->json('links');

    expect($links['next'])->toBe(url('/live/json/v2/events/group/Feed/max/2?page=2'))
        ->and($links['first'])->toBe(url('/live/json/v2/events/group/Feed/max/2'));
});

it('serves a harvested image by its group and file name, with or without transform segments and a revision marker', function (string $path): void {
    Storage::fake('public');
    Storage::disk('public')->put('images/52/photo.jpg', 'jpeg bytes');

    $response = $this->get('/live/image/'.$path)->assertOk()->assertHeader('Cache-Control', 'max-age=86400, public');

    expect(narrowTo($response->baseResponse, BinaryFileResponse::class)->getFile()->getPathname())->toBe(Storage::disk('public')->path('images/52/photo.jpg'));
})->with([
    'plain' => ['52/photo.jpg'],
    'with transforms' => ['52/width/80/height/60/photo.jpg'],
    'with a revision marker' => ['52/photo.rev.123456.jpg'],
]);

it('answers not found for an image that is not stored or a path that names none', function (string $path): void {
    Storage::fake('public');
    Storage::disk('public')->put('images/52/photo.jpg', 'jpeg bytes');

    $this->get('/live/image/'.$path)->assertNotFound();
})->with([
    'another group' => ['53/photo.jpg'],
    'another file' => ['52/other.jpg'],
    'no file name' => ['52/'],
    'no group' => ['photo.jpg'],
    'a group that is not a number' => ['abc/photo.jpg'],
]);
