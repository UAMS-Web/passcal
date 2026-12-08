<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\Group;
use App\Models\Image;
use App\Models\Widget;
use App\Services\Accessibility\PublishGate;

/**
 * The LiveWhale-compatible JSON and iCalendar feeds, the widget renderer, the
 * lwcw.js script route, the accessibility publish gate and the event detail page.
 */
/**
 * @param  array<string, mixed>  $attrs
 * @param  array<string, mixed>  $instanceAttrs
 */
function feedEvent(array $attrs = [], array $instanceAttrs = []): Event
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

it('serves the v1 JSON feed in the LiveWhale shape', function (): void {
    feedEvent(['title' => 'Feed Shape Event']);

    $response = $this->get('/live/json/events');

    $response->assertOk();

    /** @var array<string, mixed> $item */
    $item = $response->json('0');

    expect($item['title'])->toBe('Feed Shape Event')
        // The compatibility contract: LiveWhale v1 field names present.
        ->and($item)->toHaveKeys([
            'id', 'gid', 'group_title', 'url', 'date', 'date_utc', 'date_iso', 'date_ts',
            'tz_offset', 'timezone', 'is_all_day', 'repeats', 'description', 'location',
            'event_types', 'event_types_audience', 'tags', 'tags_global', 'last_modified',
        ])
        // Booleans must serialize as 1 or null.
        ->and($item['is_all_day'])->toBeNull();
});

it('filters the feed by group segment', function (): void {
    feedEvent();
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
});

it('keeps unpublished events out of the feeds', function (): void {
    feedEvent(['status' => 'pending']);

    $this->get('/live/json/events')->assertOk()->assertJsonCount(0);
});

it('serves an iCalendar feed subscribers can read', function (): void {
    feedEvent(['title' => 'ICS Event']);

    $body = $this->get('/live/ical/events')->assertOk()->getContent();

    expect($body)->toContain('BEGIN:VCALENDAR', 'SUMMARY:ICS Event', 'X-LIVEWHALE-TYPE:events');
});

it('renders a saved widget by its LiveWhale id', function (): void {
    feedEvent(['title' => 'Widget Event']);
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
});

it('serves lwcw.js at the path WordPress hardcodes', function (): void {
    $this->get('/livewhale/theme/core/scripts/lwcw.js')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8');
});

it('blocks an image without alt text at the publish gate', function (): void {
    $event = feedEvent(['status' => 'pending']);
    $image = Image::create(['filename' => 'photo', 'extension' => 'jpg', 'alt' => null]);
    $event->images()->attach($image, ['position' => 0]);

    $result = app(PublishGate::class)->publish($event->load('images'));

    expect($result->passed())->toBeFalse()
        ->and(stored($event)->status)->toBe('pending')
        ->and(stored($event)->a11y_status)->toBe('failed');
});

it('passes a decorative image and publishes', function (): void {
    $event = feedEvent(['status' => 'pending']);
    $image = Image::create(['filename' => 'border', 'extension' => 'png', 'is_decorative' => true]);
    $event->images()->attach($image, ['position' => 0]);

    $result = app(PublishGate::class)->publish($event->load('images'));

    expect($result->passed())->toBeTrue()
        ->and(stored($event)->status)->toBe('published');
});

it('blocks meaningless link text and inline color', function (): void {
    $event = feedEvent([
        'status' => 'pending',
        'description' => '<p><a href="https://x.test">click here</a> and '
            .'<span style="color:#eee">low contrast text</span></p>',
    ]);

    $result = app(PublishGate::class)->publish($event);

    expect($result->passed())->toBeFalse()
        ->and(array_column($result->failures, 'check'))->toContain('link_text', 'inline_color');
});

it('demotes a published event that now fails the gate', function (): void {
    $event = feedEvent([
        'status' => 'published',
        'description' => '<h1>Wrong level heading</h1>',
    ]);

    app(PublishGate::class)->publish($event);

    expect(stored($event)->status)->toBe('pending');
});

it('renders the event detail page', function (): void {
    $event = feedEvent(['title' => 'Detail Page Event', 'slug' => 'detail-page-event']);

    $this->get("/test-group/event/{$event->id}-detail-page-event")
        ->assertOk()
        ->assertSee('Detail Page Event');
});
