<?php

/**
 * Reading an ICS feed: App\Services\Sync\Providers\IcsProvider.
 */

declare(strict_types=1);

// cspell:ignore webcal vevent passcal VCALENDAR PRODID DTSTART DTEND FMTTYPE RRULE

use App\Models\LinkedCalendar;
use App\Services\Sync\ExternalEvent;
use App\Services\Sync\Providers\IcsProvider;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

/** @param list<string> $events one VEVENT body per entry, without BEGIN and END lines */
function icsFeed(array $events): string
{
    $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Test//EN'];
    foreach ($events as $event) {
        $lines[] = 'BEGIN:VEVENT';
        $lines[] = $event;
        $lines[] = 'END:VEVENT';
    }
    $lines[] = 'END:VCALENDAR';

    return implode("\r\n", $lines)."\r\n";
}

/** @return list<ExternalEvent> */
function readIcs(string $body, string $url = 'https://feeds.test/a.ics', string $from = '2027-01-01', string $until = '2027-12-31'): array
{
    Http::fake(['*' => Http::response($body)]);

    return (new IcsProvider)->fetch(
        new LinkedCalendar(['url' => $url]),
        CarbonImmutable::parse($from, 'UTC'),
        CarbonImmutable::parse($until, 'UTC'),
    );
}

it('turns a webcal address into an https one, at the start only', function (string $url, string $requested): void {
    readIcs(icsFeed([]), $url);

    Http::assertSent(fn (Request $request): bool => $request->url() === $requested);
})->with([
    ['webcal://feeds.test/a.ics', 'https://feeds.test/a.ics'],
    ['https://feeds.test/webcal.ics', 'https://feeds.test/webcal.ics'],
]);

it('tries a failing feed a second time', function (): void {
    Sleep::fake();
    Http::fake(['*' => Http::sequence()->push('', 500)->push(icsFeed(["UID:a\r\nSUMMARY:A\r\nDTSTART:20270312T180000Z"]))]);
    $events = (new IcsProvider)->fetch(new LinkedCalendar(['url' => 'https://feeds.test/a.ics']), CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-12-31'));

    expect($events)->toHaveCount(1);
    Http::assertSentCount(2);
    Sleep::assertSlept(fn (CarbonInterval $duration): bool => $duration->totalMilliseconds === 1000.0, 1);

});

it('gives up on a feed that keeps failing, after two tries', function (): void {
    Sleep::fake();
    Http::fake(['*' => Http::response('', 500)]);

    expect(fn (): array => (new IcsProvider)->fetch(new LinkedCalendar(['url' => 'https://feeds.test/a.ics']), CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-12-31')))
        ->toThrow(RequestException::class);
    Http::assertSentCount(2);
});

it('reads a calendar with no address as an empty request', function (): void {
    Http::fake(['*' => Http::response(icsFeed([]))]);

    expect((new IcsProvider)->fetch(new LinkedCalendar, CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-12-31')))->toBe([]);
});

it('describes a single event', function (): void {
    config(['passcal.timezone' => 'America/New_York']);
    $events = readIcs(icsFeed([implode("\r\n", [
        'UID:abc-1', 'SUMMARY:  Town hall  ', 'DESCRIPTION:  Plain words  ', 'LOCATION:  Room 4 ', 'URL: https://uams.test/e ',
        'DTSTART:20270312T180000Z', 'DTEND:20270312T203000Z',
    ])]));

    expect($events)->toHaveCount(1);

    $event = $events[0];

    expect($event->uid)->toBe('abc-1')
        ->and($event->title)->toBe('Town hall')
        ->and($event->descriptionHtml)->toBe('Plain words')
        ->and($event->location)->toBe('Room 4')
        ->and($event->url)->toBe('https://uams.test/e')
        ->and($event->allDay)->toBeFalse()
        ->and($event->timezone)->toBe('America/New_York')
        ->and($event->onlineUrl)->toBeNull()
        ->and($event->occurrences)->toHaveCount(1)
        ->and($event->occurrences[0]['start']->toDateTimeString())->toBe('2027-03-12 18:00:00')
        ->and($event->occurrences[0]['start']->getTimezone()->getName())->toBe('UTC')
        ->and(present($event->occurrences[0]['end'])->toDateTimeString())->toBe('2027-03-12 20:30:00')
        ->and($event->occurrences[0]['canceled'])->toBeFalse();
});

it('falls back for what the feed leaves out', function (): void {
    $event = readIcs(icsFeed(["UID:a\r\nDTSTART:20270312T180000Z"]))[0];

    expect($event->title)->toBe('Untitled event')
        ->and($event->descriptionHtml)->toBeNull()
        ->and($event->location)->toBeNull()
        ->and($event->url)->toBeNull()
        ->and($event->occurrences[0]['end'])->toBeNull();
});

it('treats blank text fields as missing', function (): void {
    $event = readIcs(icsFeed(["UID:a\r\nSUMMARY: \r\nDESCRIPTION:  \r\nLOCATION: \r\nURL: \r\nDTSTART:20270312T180000Z"]))[0];

    expect($event->title)->toBe('Untitled event')
        ->and($event->descriptionHtml)->toBeNull()
        ->and($event->location)->toBeNull()
        ->and($event->url)->toBeNull();
});

it('prefers the rich description when there is one', function (): void {
    $event = readIcs(icsFeed(["UID:a\r\nSUMMARY:A\r\nDESCRIPTION:Plain\r\nX-ALT-DESC;FMTTYPE=text/html:<p>Rich</p>\r\nDTSTART:20270312T180000Z"]))[0];

    expect($event->descriptionHtml)->toBe('<p>Rich</p>');
});

it('names an event without an id from its summary and start, so a repeat run finds it again', function (): void {
    $feed = icsFeed([
        "SUMMARY:First\r\nDTSTART:20270312T180000Z",
        "SUMMARY:Second\r\nDTSTART:20270312T180000Z",
        "SUMMARY:First\r\nDTSTART:20270313T180000Z",
    ]);
    $events = readIcs($feed);

    expect(array_map(fn (ExternalEvent $e): string => $e->uid, $events))->toBe([
        md5('First20270312T180000Z'), md5('Second20270312T180000Z'), md5('First20270313T180000Z'),
    ]);
});

it('reads an all-day event, whose end date is not part of it', function (): void {
    $events = readIcs(icsFeed([
        "UID:day\r\nSUMMARY:Day\r\nDTSTART;VALUE=DATE:20270312\r\nDTEND;VALUE=DATE:20270314",
        "UID:open\r\nSUMMARY:Open\r\nDTSTART;VALUE=DATE:20270320",
        "UID:timed\r\nSUMMARY:Timed\r\nDTSTART:20270322T100000Z\r\nDTEND:20270323T100000Z",
    ]));
    [$day, $open, $timed] = $events;

    expect($day->allDay)->toBeTrue()
        ->and($day->occurrences[0]['start']->toDateTimeString())->toBe('2027-03-12 00:00:00')
        ->and(present($day->occurrences[0]['end'])->toDateTimeString())->toBe('2027-03-13 00:00:00')
        ->and($open->allDay)->toBeTrue()
        ->and($open->occurrences[0]['end'])->toBeNull()
        ->and($timed->allDay)->toBeFalse()
        ->and(present($timed->occurrences[0]['end'])->toDateTimeString())->toBe('2027-03-23 10:00:00');
});

it('marks a canceled occurrence however the status is written', function (string $status, bool $canceled): void {
    $event = readIcs(icsFeed(["UID:a\r\nSUMMARY:A\r\n{$status}DTSTART:20270312T180000Z"]))[0];

    expect($event->occurrences[0]['canceled'])->toBe($canceled);
})->with([
    ['STATUS:CANCELLED'."\r\n", true],
    ['STATUS:cancelled'."\r\n", true],
    ['STATUS:CONFIRMED'."\r\n", false],
    ['', false],
]);

it('expands a repeating event into occurrences of one series, inside the window only', function (): void {
    $events = readIcs(
        icsFeed(["UID:rep\r\nSUMMARY:Daily\r\nDTSTART:20270301T180000Z\r\nDTEND:20270301T190000Z\r\nRRULE:FREQ=DAILY;COUNT=10"]),
        from: '2027-03-03',
        until: '2027-03-06',
    );

    expect($events)->toHaveCount(1)
        ->and(array_map(fn (array $o): string => $o['start']->format('m-d H:i'), $events[0]->occurrences))
        ->toBe(['03-03 18:00', '03-04 18:00', '03-05 18:00'])
        ->and(present($events[0]->occurrences[1]['end'])->format('m-d H:i'))->toBe('03-04 19:00');
});
