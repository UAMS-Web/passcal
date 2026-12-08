<?php

/**
 * Reading a Microsoft 365 calendar: App\Services\Sync\Providers\GraphProvider.
 */

declare(strict_types=1);

// cspell:ignore passcal calendarView odata nextLink seriesMasterId isAllDay isCancelled onlineMeeting joinUrl webLink microsoftonline

use App\Models\LinkedCalendar;
use App\Services\Sync\ExternalEvent;
use App\Services\Sync\Providers\GraphProvider;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Cache::flush();
    config(['passcal.graph' => ['tenant_id' => 'tenant-1', 'client_id' => 'client-1', 'client_secret' => 'secret-1']]);
});

/**
 * @param  list<array<string, mixed>>  $pages  response bodies, in order
 * @param  array<string, mixed>  $state
 * @return list<ExternalEvent>
 */
function readGraph(array $pages, string $mailbox = 'events@uams.test', array $state = []): array
{
    Http::swap(new Factory);
    $sequence = Http::sequence();
    foreach ($pages as $page) {
        $sequence->push($page);
    }
    Http::fake([
        'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok-1']),
        'graph.microsoft.com/*' => $sequence,
    ]);

    return (new GraphProvider)->fetch(
        new LinkedCalendar(['url' => $mailbox, 'sync_state' => $state]),
        CarbonImmutable::parse('2027-03-01 06:00:00', 'UTC'),
        CarbonImmutable::parse('2027-04-01 06:00:00', 'UTC'),
    );
}

/**
 * @param  array<string, mixed>  $attributes
 * @return array<string, mixed>
 */
function graphItem(string $id, array $attributes = []): array
{
    return array_merge([
        'id' => $id, 'subject' => 'Review', 'start' => ['dateTime' => '2027-03-12T18:00:00.0000000', 'timeZone' => 'UTC'],
        'end' => ['dateTime' => '2027-03-12T19:00:00.0000000', 'timeZone' => 'UTC'],
    ], $attributes);
}

it('is configured only when the tenant, client and secret are all set', function (array $settings, bool $configured): void {
    config(['passcal.graph' => $settings]);

    expect(GraphProvider::configured())->toBe($configured);
})->with([
    'all set' => [['tenant_id' => 't', 'client_id' => 'c', 'client_secret' => 's'], true],
    'no tenant' => [['tenant_id' => '', 'client_id' => 'c', 'client_secret' => 's'], false],
    'no client' => [['tenant_id' => 't', 'client_id' => null, 'client_secret' => 's'], false],
    'no secret' => [['tenant_id' => 't', 'client_id' => 'c', 'client_secret' => ''], false],
    'nothing' => [[], false],
]);

it('asks for the calendar view of the mailbox over the window', function (): void {
    readGraph([['value' => []]]);

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://graph.microsoft.com/v1.0/users/events@uams.test/calendarView?')
        && $request->method() === 'GET'
        && $request->hasHeader('Authorization', 'Bearer tok-1')
        && $request->data() === [
            'startDateTime' => '2027-03-01T06:00:00+00:00',
            'endDateTime' => '2027-04-01T06:00:00+00:00',
            '$top' => 100,
            '$select' => 'id,seriesMasterId,subject,body,start,end,isAllDay,isCancelled,location,onlineMeeting,webLink,type',
        ]);
});

it('asks for one calendar of a mailbox when a calendar id is saved', function (): void {
    readGraph([['value' => []]], state: ['calendar_id' => 'cal-9']);

    Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), 'https://graph.microsoft.com/v1.0/users/events@uams.test/calendars/cal-9/calendarView?'));
});

it('signs in with the client credentials and reuses the token for under 50 minutes', function (): void {
    $this->travelTo('2027-03-10 12:00:00');
    readGraph([['value' => []], ['value' => []], ['value' => []], ['value' => []]]);
    $tokenRequests = fn (): int => Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'login.microsoftonline.com'))->count();

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://login.microsoftonline.com/tenant-1/oauth2/v2.0/token'
        && $request->method() === 'POST'
        && $request->isForm()
        && $request->data() === [
            'client_id' => 'client-1', 'client_secret' => 'secret-1',
            'scope' => 'https://graph.microsoft.com/.default', 'grant_type' => 'client_credentials',
        ]);

    $fetch = fn (): array => (new GraphProvider)->fetch(new LinkedCalendar(['url' => 'a@uams.test']), CarbonImmutable::now(), CarbonImmutable::now()->addDay());
    $fetch();
    $this->travelTo('2027-03-10 12:49:59');
    $fetch();

    expect($tokenRequests())->toBe(1);

    $this->travelTo('2027-03-10 12:50:00');
    $fetch();

    expect($tokenRequests())->toBe(2);
});

it('stops when the token cannot be had', function (): void {
    Http::fake(['login.microsoftonline.com/*' => Http::response('', 401)]);

    expect(fn (): array => (new GraphProvider)->fetch(new LinkedCalendar(['url' => 'a@uams.test']), CarbonImmutable::now(), CarbonImmutable::now()->addDay()))
        ->toThrow(RequestException::class);
});

it('stops when the calendar cannot be read', function (): void {
    Http::fake([
        'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok-1']),
        'graph.microsoft.com/*' => Http::response('', 403),
    ]);

    expect(fn (): array => (new GraphProvider)->fetch(new LinkedCalendar(['url' => 'a@uams.test']), CarbonImmutable::now(), CarbonImmutable::now()->addDay()))
        ->toThrow(RequestException::class);
});

it('follows the link to the next page until there is none', function (): void {
    $events = readGraph([
        ['value' => [graphItem('one')], '@odata.nextLink' => 'https://graph.microsoft.com/v1.0/next-page?skip=1'],
        ['value' => [graphItem('two')], '@odata.nextLink' => 'https://graph.microsoft.com/v1.0/next-page?skip=2'],
        ['value' => [graphItem('three')]],
    ]);

    expect(array_map(fn (ExternalEvent $e): string => $e->uid, $events))->toBe(['one', 'two', 'three']);

    $urls = Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'graph.microsoft.com'))->map(fn (array $pair): string => $pair[0]->url())->all();

    expect($urls)->toHaveCount(3)
        // The link carries the paging token, so it is requested as it came.
        ->and($urls)->toContain('https://graph.microsoft.com/v1.0/next-page?skip=1', 'https://graph.microsoft.com/v1.0/next-page?skip=2');
});

it('reads a page with no events as no events', function (): void {
    expect(readGraph([[]]))->toBe([])
        ->and(readGraph([['value' => []]]))->toBe([]);
});

it('groups the occurrences of a series, and keeps a single event on its own', function (): void {
    $events = readGraph([['value' => [
        graphItem('occ-1', ['seriesMasterId' => 'master', 'start' => ['dateTime' => '2027-03-12T18:00:00', 'timeZone' => 'UTC']]),
        graphItem('solo'),
        graphItem('occ-2', ['seriesMasterId' => 'master', 'start' => ['dateTime' => '2027-03-19T18:00:00', 'timeZone' => 'UTC']]),
        graphItem('12345'),
    ]]]);

    expect(array_map(fn (ExternalEvent $e): string => $e->uid, $events))->toBe(['master', 'solo', '12345'])
        ->and(array_map(fn (array $o): string => $o['start']->format('m-d'), $events[0]->occurrences))->toBe(['03-12', '03-19'])
        ->and($events[1]->occurrences)->toHaveCount(1);
});

it('describes an event from its first occurrence', function (): void {
    config(['passcal.timezone' => 'America/New_York']);
    $event = readGraph([['value' => [graphItem('a', [
        'subject' => '  Review  ', 'body' => ['contentType' => 'html', 'content' => '<p>Agenda</p>'],
        'location' => ['displayName' => 'Room 4'], 'webLink' => 'https://outlook.test/a', 'isAllDay' => true,
        'onlineMeeting' => ['joinUrl' => 'https://meet.test/a'],
    ])]]])[0];

    expect($event->title)->toBe('Review')
        ->and($event->descriptionHtml)->toBe('<p>Agenda</p>')
        ->and($event->location)->toBe('Room 4')
        ->and($event->url)->toBe('https://outlook.test/a')
        ->and($event->allDay)->toBeTrue()
        ->and($event->timezone)->toBe('America/New_York')
        ->and($event->onlineUrl)->toBe('https://meet.test/a');
});

it('falls back for what the item leaves out', function (): void {
    $event = readGraph([['value' => [['id' => 'a', 'start' => ['dateTime' => '2027-03-12T18:00:00']]]]])[0];

    expect($event->title)->toBe('Untitled event')
        ->and($event->descriptionHtml)->toBe('')
        ->and($event->location)->toBeNull()
        ->and($event->url)->toBeNull()
        ->and($event->allDay)->toBeFalse()
        ->and($event->onlineUrl)->toBeNull()
        ->and($event->occurrences[0]['end'])->toBeNull()
        ->and($event->occurrences[0]['canceled'])->toBeFalse();
});

it('treats a blank subject as untitled', function (): void {
    expect(readGraph([['value' => [graphItem('a', ['subject' => '   '])]]])[0]->title)->toBe('Untitled event')
        ->and(readGraph([['value' => [graphItem('a', ['subject' => ''])]]])[0]->title)->toBe('Untitled event');
});

it('keeps an html body and escapes any other', function (array $body, string $html): void {
    expect(readGraph([['value' => [graphItem('a', ['body' => $body])]]])[0]->descriptionHtml)->toBe($html);
})->with([
    'html' => [['contentType' => 'html', 'content' => '<p>A & B</p>'], '<p>A & B</p>'],
    'text' => [['contentType' => 'text', 'content' => 'A & <B>'], 'A &amp; &lt;B&gt;'],
    'no type' => [['content' => 'A & B'], 'A &amp; B'],
    'no content' => [['contentType' => 'text'], ''],
]);

it('reads each time in the zone Graph names, or UTC when it names none', function (): void {
    $event = readGraph([['value' => [
        graphItem('a', ['start' => ['dateTime' => '2027-03-12T12:00:00.0000000', 'timeZone' => 'America/Chicago'], 'end' => ['dateTime' => '2027-03-12T13:30:00', 'timeZone' => 'America/Chicago']]),
        graphItem('a', ['seriesMasterId' => 'a', 'start' => ['dateTime' => '2027-03-13T12:00:00'], 'end' => ['dateTime' => '2027-03-13T13:00:00']]),
    ]]])[0];
    [$first] = $event->occurrences;

    expect($first['start']->toDateTimeString())->toBe('2027-03-12 18:00:00')
        ->and($first['start']->getTimezone()->getName())->toBe('UTC')
        ->and(present($first['end'])->toDateTimeString())->toBe('2027-03-12 19:30:00');
});

it('reads a time with no zone as UTC', function (): void {
    $event = readGraph([['value' => [graphItem('a', ['start' => ['dateTime' => '2027-03-13T12:00:00'], 'end' => ['dateTime' => '2027-03-13T13:00:00']])]]])[0];

    expect($event->occurrences[0]['start']->toDateTimeString())->toBe('2027-03-13 12:00:00')
        ->and(present($event->occurrences[0]['end'])->toDateTimeString())->toBe('2027-03-13 13:00:00');
});

it('reads the flags of an item as true or false', function (): void {
    $event = readGraph([['value' => [graphItem('a', ['isAllDay' => 1, 'isCancelled' => 1])]]])[0];

    expect($event->allDay)->toBeTrue()
        ->and($event->occurrences[0]['canceled'])->toBeTrue();
});

it('marks a canceled occurrence', function (): void {
    $event = readGraph([['value' => [
        graphItem('a', ['seriesMasterId' => 'm', 'isCancelled' => true]),
        graphItem('b', ['seriesMasterId' => 'm', 'isCancelled' => false]),
        graphItem('c', ['seriesMasterId' => 'm']),
    ]]])[0];

    expect(array_column($event->occurrences, 'canceled'))->toBe([true, false, false]);
});
