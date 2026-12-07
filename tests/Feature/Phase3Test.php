<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\Group;
use App\Models\LinkedCalendar;
use App\Models\User;
use App\Services\Sync\CalendarSync;
use App\Services\Sync\HtmlSanitizer;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Http;

/**
 * Roles and permissions, linked-calendar sync (ICS and Microsoft Graph), the
 * Graph webhook validation handshake, the HTML sanitizer and the SSO routes.
 */
function phase3Group(): Group
{
    return Group::firstOrCreate(['slug' => 'g'], ['name' => 'G', 'timezone' => 'America/Chicago']);
}

function phase3User(string $role, ?Group $group = null): User
{
    $user = User::create([
        'name' => "u-{$role}", 'email' => "{$role}@test.test", 'password' => 'x',
    ]);
    $user->groups()->attach($group ?? phase3Group(), ['role' => $role]);

    return $user;
}

function phase3Event(): Event
{
    $event = Event::create([
        'group_id' => phase3Group()->id, 'title' => 'E', 'status' => 'pending',
        'visibility' => 'public', 'starts_at' => now()->addDay(),
        'timezone' => 'America/Chicago', 'recurrence' => 'none',
    ]);
    $event->instances()->create(['starts_at' => $event->starts_at]);

    return $event;
}

function phase3Feed(): LinkedCalendar
{
    return LinkedCalendar::create([
        'group_id' => phase3Group()->id, 'title' => 'Feed', 'provider' => 'ics',
        'url' => 'https://feeds.test/cal.ics', 'is_active' => true,
    ]);
}

/**
 * An ICS feed with one event, UID abc-1, starting at $start and lasting an hour.
 */
function phase3Ics(CarbonInterface $start): string
{
    return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Test//EN\r\n"
        ."BEGIN:VEVENT\r\nUID:abc-1\r\nDTSTART:{$start->format('Ymd\THis\Z')}\r\n"
        ."DTEND:{$start->addHour()->format('Ymd\THis\Z')}\r\n"
        ."SUMMARY:Synced Event\r\nDESCRIPTION:Hello\r\nLOCATION:Room 1\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
}

// Roles and permissions

it('lets an editor update but not publish', function (): void {
    $event = phase3Event();
    $editor = phase3User('editor');

    expect($editor->can('update', $event))->toBeTrue()
        ->and($editor->can('publish', $event))->toBeFalse();
});

it('lets a publisher publish in their own group only', function (): void {
    $event = phase3Event();
    $publisher = phase3User('publisher');

    $other = Group::create(['name' => 'Other', 'slug' => 'other', 'timezone' => 'America/Chicago']);
    $foreign = Event::create([
        'group_id' => $other->id, 'title' => 'F', 'status' => 'pending',
        'visibility' => 'public', 'starts_at' => now(), 'timezone' => 'America/Chicago',
        'recurrence' => 'none',
    ]);

    expect($publisher->can('publish', $event))->toBeTrue()
        ->and($publisher->can('publish', $foreign))->toBeFalse();
});

it('lets a curator publish across groups', function (): void {
    $other = Group::create(['name' => 'Other2', 'slug' => 'other2', 'timezone' => 'America/Chicago']);
    $curator = phase3User('curator', $other);

    expect($curator->can('publish', phase3Event()))->toBeTrue();
});

// Linked-calendar sync

it('publishes a passing event from an ICS sync', function (): void {
    Http::fake(['feeds.test/*' => Http::response(phase3Ics(now()->addDays(3)->utc()))]);

    $stats = app(CalendarSync::class)->sync(phase3Feed());

    expect($stats['synced'])->toBe(1)
        ->and($stats['published'])->toBe(1);

    $event = Event::where('external_uid', 'abc-1')->firstOrFail();

    expect($event->status)->toBe('published')
        ->and($event->location_text)->toBe('Room 1')
        ->and($event->instances)->toHaveCount(1);
});

it('queues a failing event instead of publishing it', function (): void {
    $start = now()->addDays(3)->utc();
    $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//T//EN\r\nBEGIN:VEVENT\r\n"
        ."UID:bad-1\r\nDTSTART:{$start->format('Ymd\THis\Z')}\r\nSUMMARY:Bad Links\r\n"
        ."X-ALT-DESC;FMTTYPE=text/html:<p><a href=\"https://x.test\">click here</a></p>\r\n"
        ."END:VEVENT\r\nEND:VCALENDAR\r\n";
    Http::fake(['feeds.test/*' => Http::response($ics)]);

    $stats = app(CalendarSync::class)->sync(phase3Feed());

    expect($stats['queued'])->toBe(1);

    $event = Event::where('external_uid', 'bad-1')->firstOrFail();

    expect($event->status)->toBe('pending')
        ->and($event->a11y_status)->toBe('failed');
});

it('hides events that were removed from the feed', function (): void {
    $calendar = phase3Feed();
    Event::create([
        'group_id' => phase3Group()->id, 'title' => 'Gone', 'status' => 'published',
        'visibility' => 'public', 'starts_at' => now()->addDay(), 'timezone' => 'America/Chicago',
        'recurrence' => 'none', 'linked_calendar_id' => $calendar->id, 'external_uid' => 'gone-1',
    ]);
    Http::fake(['feeds.test/*' => Http::response(phase3Ics(now()->addDays(3)->utc()))]);

    $stats = app(CalendarSync::class)->sync($calendar);

    expect($stats['removed'])->toBe(1)
        ->and(Event::where('external_uid', 'gone-1')->firstOrFail()->status)->toBe('hidden');
});

it('maps the Graph calendar view to events', function (): void {
    Http::fake([
        'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok']),
        'graph.microsoft.com/*' => Http::response(['value' => [[
            'id' => 'occ1', 'seriesMasterId' => 'master1', 'subject' => 'Graph Event',
            'body' => ['contentType' => 'html', 'content' => '<p>Body</p>'],
            'start' => ['dateTime' => now()->addDays(2)->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
            'end' => ['dateTime' => now()->addDays(2)->addHour()->format('Y-m-d\TH:i:s'), 'timeZone' => 'UTC'],
            'isAllDay' => false, 'isCancelled' => false,
            'location' => ['displayName' => 'Conf Room'],
            'webLink' => 'https://outlook.test/x',
        ]]]),
    ]);
    config(['passcal.graph.tenant_id' => 't', 'passcal.graph.client_id' => 'c', 'passcal.graph.client_secret' => 's']);

    $calendar = LinkedCalendar::create([
        'group_id' => phase3Group()->id, 'title' => 'Dept', 'provider' => 'microsoft_graph',
        'url' => 'dept@uams.edu', 'is_active' => true,
    ]);

    $stats = app(CalendarSync::class)->sync($calendar);

    expect($stats['synced'])->toBe(1);

    $event = Event::where('external_uid', 'master1')->firstOrFail();

    expect($event->title)->toBe('Graph Event')
        ->and($event->location_text)->toBe('Conf Room');
});

it('answers the Graph webhook validation handshake', function (): void {
    config(['passcal.graph.webhook_secret' => 'shared-secret']);

    $this->post('/webhooks/graph?validationToken=abc123')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('abc123');
});

// Sanitizer

it('strips Word cruft and styles', function (): void {
    $dirty = '<p style="color:red" onclick="x()">Hi<o:p></o:p></p><script>bad()</script>';

    expect(app(HtmlSanitizer::class)->sanitize($dirty))->toBe('<p>Hi</p>');
});

it('wraps plain text in a paragraph', function (): void {
    expect(app(HtmlSanitizer::class)->sanitize('Just text'))->toBe('<p>Just text</p>');
});

// SSO

it('answers 404 on the SSO routes when SSO is disabled', function (): void {
    $this->get('/auth/microsoft')->assertNotFound();
});
