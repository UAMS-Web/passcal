<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Group;
use App\Models\LinkedCalendar;
use App\Models\User;
use App\Services\Sync\CalendarSync;
use App\Services\Sync\HtmlSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase3Test extends TestCase
{
    use RefreshDatabase;

    private function group(): Group
    {
        return Group::firstOrCreate(['slug' => 'g'], ['name' => 'G', 'timezone' => 'America/Chicago']);
    }

    private function user(string $role, ?Group $group = null): User
    {
        $user = User::create([
            'name' => "u-{$role}", 'email' => "{$role}@test.test", 'password' => 'x',
        ]);
        $user->groups()->attach($group ?? $this->group(), ['role' => $role]);

        return $user;
    }

    private function event(): Event
    {
        $event = Event::create([
            'group_id' => $this->group()->id, 'title' => 'E', 'status' => 'pending',
            'visibility' => 'public', 'starts_at' => now()->addDay(),
            'timezone' => 'America/Chicago', 'recurrence' => 'none',
        ]);
        $event->instances()->create(['starts_at' => $event->starts_at]);

        return $event;
    }

    // ── Roles & permissions ─────────────────────────────────────────────

    public function test_editor_can_update_but_not_publish(): void
    {
        $event = $this->event();
        $editor = $this->user('editor');

        $this->assertTrue($editor->can('update', $event));
        $this->assertFalse($editor->can('publish', $event));
    }

    public function test_publisher_can_publish_in_own_group_only(): void
    {
        $event = $this->event();
        $publisher = $this->user('publisher');

        $other = Group::create(['name' => 'Other', 'slug' => 'other', 'timezone' => 'America/Chicago']);
        $foreign = Event::create([
            'group_id' => $other->id, 'title' => 'F', 'status' => 'pending',
            'visibility' => 'public', 'starts_at' => now(), 'timezone' => 'America/Chicago',
            'recurrence' => 'none',
        ]);

        $this->assertTrue($publisher->can('publish', $event));
        $this->assertFalse($publisher->can('publish', $foreign));
    }

    public function test_curator_crosses_groups(): void
    {
        $other = Group::create(['name' => 'Other2', 'slug' => 'other2', 'timezone' => 'America/Chicago']);
        $curator = $this->user('curator', $other);

        $this->assertTrue($curator->can('publish', $this->event()));
    }

    // ── Linked-calendar sync ────────────────────────────────────────────

    private const string ICS = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Test//EN\r\n"
        ."BEGIN:VEVENT\r\nUID:abc-1\r\nDTSTART:%s\r\nDTEND:%s\r\n"
        ."SUMMARY:Synced Event\r\nDESCRIPTION:Hello\r\nLOCATION:Room 1\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

    public function test_ics_sync_publishes_passing_event(): void
    {
        $start = now()->addDays(3)->utc();
        Http::fake(['feeds.test/*' => Http::response(sprintf(
            self::ICS,
            $start->format('Ymd\THis\Z'),
            $start->addHour()->format('Ymd\THis\Z'),
        ))]);

        $calendar = LinkedCalendar::create([
            'group_id' => $this->group()->id, 'title' => 'Feed', 'provider' => 'ics',
            'url' => 'https://feeds.test/cal.ics', 'is_active' => true,
        ]);

        $stats = app(CalendarSync::class)->sync($calendar);

        $this->assertSame(1, $stats['synced']);
        $this->assertSame(1, $stats['published']);
        $event = Event::where('external_uid', 'abc-1')->first();
        $this->assertSame('published', $event->status);
        $this->assertSame('Room 1', $event->location_text);
        $this->assertCount(1, $event->instances);
    }

    public function test_sync_queues_failing_event_instead_of_publishing(): void
    {
        $start = now()->addDays(3)->utc();
        $ics = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//T//EN\r\nBEGIN:VEVENT\r\n"
            ."UID:bad-1\r\nDTSTART:{$start->format('Ymd\THis\Z')}\r\nSUMMARY:Bad Links\r\n"
            ."X-ALT-DESC;FMTTYPE=text/html:<p><a href=\"https://x.test\">click here</a></p>\r\n"
            ."END:VEVENT\r\nEND:VCALENDAR\r\n";
        Http::fake(['feeds.test/*' => Http::response($ics)]);

        $calendar = LinkedCalendar::create([
            'group_id' => $this->group()->id, 'title' => 'Feed', 'provider' => 'ics',
            'url' => 'https://feeds.test/cal.ics', 'is_active' => true,
        ]);

        $stats = app(CalendarSync::class)->sync($calendar);

        $this->assertSame(1, $stats['queued']);
        $event = Event::where('external_uid', 'bad-1')->first();
        $this->assertSame('pending', $event->status);
        $this->assertSame('failed', $event->a11y_status);
    }

    public function test_sync_hides_events_removed_from_feed(): void
    {
        $calendar = LinkedCalendar::create([
            'group_id' => $this->group()->id, 'title' => 'Feed', 'provider' => 'ics',
            'url' => 'https://feeds.test/cal.ics', 'is_active' => true,
        ]);
        Event::create([
            'group_id' => $this->group()->id, 'title' => 'Gone', 'status' => 'published',
            'visibility' => 'public', 'starts_at' => now()->addDay(), 'timezone' => 'America/Chicago',
            'recurrence' => 'none', 'linked_calendar_id' => $calendar->id, 'external_uid' => 'gone-1',
        ]);

        $start = now()->addDays(3)->utc();
        Http::fake(['feeds.test/*' => Http::response(sprintf(
            self::ICS,
            $start->format('Ymd\THis\Z'),
            $start->addHour()->format('Ymd\THis\Z'),
        ))]);

        $stats = app(CalendarSync::class)->sync($calendar);

        $this->assertSame(1, $stats['removed']);
        $this->assertSame('hidden', Event::where('external_uid', 'gone-1')->first()->status);
    }

    public function test_graph_provider_maps_calendar_view(): void
    {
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
            'group_id' => $this->group()->id, 'title' => 'Dept', 'provider' => 'microsoft_graph',
            'url' => 'dept@uams.edu', 'is_active' => true,
        ]);

        $stats = app(CalendarSync::class)->sync($calendar);

        $this->assertSame(1, $stats['synced']);
        $event = Event::where('external_uid', 'master1')->first();
        $this->assertSame('Graph Event', $event->title);
        $this->assertSame('Conf Room', $event->location_text);
    }

    public function test_graph_webhook_validation_handshake(): void
    {
        config(['passcal.graph.webhook_secret' => 'shared-secret']);

        $this->post('/webhooks/graph?validationToken=abc123')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('abc123');
    }

    // ── Sanitizer ───────────────────────────────────────────────────────

    public function test_sanitizer_strips_word_cruft_and_styles(): void
    {
        $dirty = '<p style="color:red" onclick="x()">Hi<o:p></o:p></p><script>bad()</script>';

        $clean = app(HtmlSanitizer::class)->sanitize($dirty);

        $this->assertSame('<p>Hi</p>', $clean);
    }

    public function test_sanitizer_wraps_plain_text(): void
    {
        $this->assertSame('<p>Just text</p>', app(HtmlSanitizer::class)->sanitize('Just text'));
    }

    // ── SSO ─────────────────────────────────────────────────────────────

    public function test_sso_routes_404_when_disabled(): void
    {
        $this->get('/auth/microsoft')->assertNotFound();
    }
}
