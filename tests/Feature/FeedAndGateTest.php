<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventInstance;
use App\Models\Group;
use App\Models\Image;
use App\Models\Widget;
use App\Services\Accessibility\PublishGate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeedAndGateTest extends TestCase
{
    use RefreshDatabase;

    private function makeEvent(array $attrs = [], array $instanceAttrs = []): Event
    {
        $group = Group::firstOrCreate(
            ['slug' => 'test-group'],
            ['name' => 'Test Group', 'timezone' => 'America/Chicago'],
        );

        $event = Event::create(array_merge([
            'group_id' => $group->id,
            'title' => 'Test Event',
            'status' => 'published',
            'visibility' => 'public',
            'starts_at' => now()->addDay()->setTime(18, 0), // UTC
            'ends_at' => now()->addDay()->setTime(19, 0),
            'timezone' => 'America/Chicago',
            'recurrence' => 'none',
        ], $attrs));

        $event->instances()->create(array_merge([
            'starts_at' => $event->starts_at,
            'ends_at' => $event->ends_at,
        ], $instanceAttrs));

        return $event;
    }

    public function test_v1_json_feed_shape(): void
    {
        $this->makeEvent(['title' => 'Feed Shape Event']);

        $response = $this->get('/live/json/events');

        $response->assertOk();
        $item = $response->json(0);
        $this->assertSame('Feed Shape Event', $item['title']);
        // The compatibility contract: LiveWhale v1 field names present.
        foreach ([
            'id', 'gid', 'group_title', 'url', 'date', 'date_utc', 'date_iso', 'date_ts',
            'tz_offset', 'timezone', 'is_all_day', 'repeats', 'description', 'location',
            'event_types', 'event_types_audience', 'tags', 'tags_global', 'last_modified',
        ] as $key) {
            $this->assertArrayHasKey($key, $item, "missing v1 field: {$key}");
        }
        $this->assertNull($item['is_all_day'], 'booleans must serialize as 1/null');
    }

    public function test_feed_filters_by_group_segment(): void
    {
        $this->makeEvent();
        $other = Group::create(['name' => 'Other', 'slug' => 'other', 'timezone' => 'America/Chicago']);
        Event::create([
            'group_id' => $other->id, 'title' => 'Other Event', 'status' => 'published',
            'visibility' => 'public', 'starts_at' => now()->addDay(), 'timezone' => 'America/Chicago',
            'recurrence' => 'none',
        ])->instances()->create(['starts_at' => now()->addDay()]);

        $this->get('/live/json/events/group/Test%20Group')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.group_title', 'Test Group');
    }

    public function test_unpublished_events_stay_out_of_feeds(): void
    {
        $this->makeEvent(['status' => 'pending']);

        $this->get('/live/json/events')->assertOk()->assertJsonCount(0);
    }

    public function test_ical_feed_is_valid_enough_for_subscribers(): void
    {
        $this->makeEvent(['title' => 'ICS Event']);

        $body = $this->get('/live/ical/events')->assertOk()->getContent();
        $this->assertStringContainsString('BEGIN:VCALENDAR', $body);
        $this->assertStringContainsString('SUMMARY:ICS Event', $body);
        $this->assertStringContainsString('X-LIVEWHALE-TYPE:events', $body);
    }

    public function test_widget_renders_saved_widget_by_livewhale_id(): void
    {
        $event = $this->makeEvent(['title' => 'Widget Event']);
        Widget::create([
            'id' => 540, // ids are preserved from LiveWhale
            'title' => 'Sidebar', 'type' => 'events',
            'args' => ['max' => '5', 'header' => 'Coming Up'],
        ]);

        $response = $this->get('/live/widget/render?id=540&format=html');

        $response->assertOk();
        $response->assertSee('lw_events_day', false); // class names the WP theme styles
        $response->assertSee('Coming Up');
        $response->assertSee('Widget Event');
    }

    public function test_lwcw_script_serves_at_wordpress_hardcoded_path(): void
    {
        $this->get('/livewhale/theme/core/scripts/lwcw.js')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8');
    }

    public function test_gate_blocks_image_without_alt(): void
    {
        $event = $this->makeEvent(['status' => 'pending']);
        $image = Image::create(['filename' => 'photo', 'extension' => 'jpg', 'alt' => null]);
        $event->images()->attach($image, ['position' => 0]);

        $result = app(PublishGate::class)->publish($event->load('images'));

        $this->assertFalse($result->passed());
        $this->assertSame('pending', $event->fresh()->status);
        $this->assertSame('failed', $event->fresh()->a11y_status);
    }

    public function test_gate_passes_decorative_image_and_publishes(): void
    {
        $event = $this->makeEvent(['status' => 'pending']);
        $image = Image::create(['filename' => 'border', 'extension' => 'png', 'is_decorative' => true]);
        $event->images()->attach($image, ['position' => 0]);

        $result = app(PublishGate::class)->publish($event->load('images'));

        $this->assertTrue($result->passed());
        $this->assertSame('published', $event->fresh()->status);
    }

    public function test_gate_blocks_meaningless_link_text_and_inline_color(): void
    {
        $event = $this->makeEvent([
            'status' => 'pending',
            'description' => '<p><a href="https://x.test">click here</a> and '
                . '<span style="color:#eee">low contrast text</span></p>',
        ]);

        $result = app(PublishGate::class)->publish($event);

        $this->assertFalse($result->passed());
        $checks = array_column($result->failures, 'check');
        $this->assertContains('link_text', $checks);
        $this->assertContains('inline_color', $checks);
    }

    public function test_gate_demotes_published_event_that_now_fails(): void
    {
        $event = $this->makeEvent([
            'status' => 'published',
            'description' => '<h1>Wrong level heading</h1>',
        ]);

        app(PublishGate::class)->publish($event);

        $this->assertSame('pending', $event->fresh()->status);
    }

    public function test_event_detail_page_renders(): void
    {
        $event = $this->makeEvent(['title' => 'Detail Page Event', 'slug' => 'detail-page-event']);

        $this->get("/test-group/event/{$event->id}-detail-page-event")
            ->assertOk()
            ->assertSee('Detail Page Event');
    }
}
