<?php

/**
 * The embeddable widget: App\Http\Controllers\WidgetController. The saved
 * settings and the inline options both come from the embed snippet.
 */

declare(strict_types=1);

// cspell:ignore livewhale lwcw

use App\Models\Event;
use App\Models\EventType;
use App\Models\Group;
use App\Models\Tag;
use App\Models\Widget;

/**
 * @param  list<string>  $tags
 * @param  array<string, mixed>  $attributes
 */
function widgetEvent(string $title, string $group, int $inDays, array $tags = [], ?string $type = null, array $attributes = []): Event
{
    $owner = Group::firstOrCreate(['slug' => strtolower($group)], ['name' => $group, 'timezone' => 'America/Chicago']);
    $start = now()->addDays($inDays)->setTime(18, 0);

    $event = Event::create(array_merge([
        'group_id' => $owner->id, 'title' => $title, 'status' => 'published', 'visibility' => 'public',
        'starts_at' => $start, 'ends_at' => $start->copy()->addHour(), 'timezone' => 'America/Chicago', 'recurrence' => 'none',
    ], $attributes));
    $event->instances()->create(['starts_at' => $event->starts_at, 'ends_at' => $event->ends_at]);

    foreach ($tags as $tag) {
        $event->tags()->attach(Tag::firstOrCreate(['title' => $tag])->id);
    }

    if ($type !== null) {
        $event->types()->attach(EventType::firstOrCreate(['title' => $type, 'dimension' => 'type'])->id);
    }

    return $event;
}

/** Three events that differ by group, type, tag, date and star. */
function widgetFixture(): void
{
    widgetEvent('Alpha talk', 'Alpha', 1, ['a'], 'Lecture');
    widgetEvent('Beta class', 'Beta', 3, ['a', 'b'], 'Seminar', ['is_starred' => true]);
    widgetEvent('Gamma fair', 'Beta', 20, ['b']);
}

/** @return list<string> the titles the widget lists, in order */
function widgetTitles(string $query): array
{
    $html = (string) test()->get('/live/widget/render?'.$query)->assertOk()->getContent();
    preg_match_all('/lw_events_title">\s*<a [^>]*>([^<]*)</', $html, $matches);

    return $matches[1];
}

it('serves the loader script with the render endpoint and a one hour cache', function (): void {
    $this->get('/livewhale/theme/core/scripts/lwcw.js')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/javascript; charset=UTF-8')
        ->assertHeader('Cache-Control', 'max-age=3600, public')
        ->assertSee((string) json_encode(url('/live/widget/render')), false);
});

it('serves the markup to any site for five minutes', function (): void {
    $this->get('/live/widget/render')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
        ->assertHeader('Access-Control-Allow-Origin', '*')
        ->assertHeader('Cache-Control', 'max-age=300, public')
        ->assertSee('No events found.');
});

it('lists events by the filters in the options', function (string $query, array $titles): void {
    widgetFixture();

    expect(widgetTitles(str_replace('{in2}', now()->addDays(2)->format('Y-m-d'), str_replace('{in5}', now()->addDays(5)->format('Y-m-d'), $query))))
        ->toBe($titles);
})->with([
    'a group' => ['group=Alpha', ['Alpha talk']],
    'a category' => ['category=Seminar', ['Beta class']],
    'a start date' => ['start_date={in2}', ['Beta class', 'Gamma fair']],
    'an end date' => ['end_date={in5}', ['Alpha talk', 'Beta class']],
    'a search' => ['search=fair', ['Gamma fair']],
    'one tag' => ['tag=a', ['Alpha talk', 'Beta class']],
    'any of several tags by default' => ['tag=a%7Cb', ['Alpha talk', 'Beta class', 'Gamma fair']],
    'any of several tags, ignoring spaces around them' => ['tag=a%7C%20b', ['Alpha talk', 'Beta class', 'Gamma fair']],
    'any of several tags when asked' => ['tag=a%7Cb&tag_mode=any', ['Alpha talk', 'Beta class', 'Gamma fair']],
    'all of several tags when asked' => ['tag=a%7Cb&tag_mode=all', ['Beta class']],
    'a number of days from today' => ['max_days=5', ['Alpha talk', 'Beta class']],
    'no limit on days when it is 0' => ['max_days=0', ['Alpha talk', 'Beta class', 'Gamma fair']],
    'only starred events' => ['only_starred=1', ['Beta class']],
    'every event when starred is off' => ['only_starred=0', ['Alpha talk', 'Beta class', 'Gamma fair']],
    'a maximum' => ['max=2', ['Alpha talk', 'Beta class']],
]);

it('lists 25 events unless told otherwise', function (): void {
    foreach (range(1, 26) as $day) {
        widgetEvent('Day '.str_pad((string) $day, 2, '0', STR_PAD_LEFT), 'Alpha', $day);
    }

    $titles = widgetTitles('');

    expect($titles)->toHaveCount(25)->and($titles[24])->toBe('Day 25');
});

it('reads the saved settings, and lets the options in the embed override them', function (): void {
    widgetFixture();
    Widget::create(['id' => 7, 'title' => 'Saved', 'type' => 'events', 'args' => ['group' => 'Alpha', 'header' => 'Saved header']]);

    $saved = $this->get('/live/widget/render?id=7')->assertSee('Saved header')->getContent();

    expect(widgetTitles('id=7'))->toBe(['Alpha talk'])
        ->and(widgetTitles('id=7&group=Beta'))->toBe(['Beta class', 'Gamma fair'])
        ->and($saved)->toContain('lw_events_header');
});

it('uses the options alone when the id names no widget, or the widget has no settings', function (): void {
    widgetFixture();
    Widget::create(['id' => 8, 'title' => 'Empty', 'type' => 'events']);

    expect(widgetTitles('id=999&group=Alpha'))->toBe(['Alpha talk'])
        ->and(widgetTitles('id=8&group=Alpha'))->toBe(['Alpha talk']);
});

it('copes with saved settings that are numbers', function (): void {
    widgetFixture();
    Widget::create(['id' => 9, 'title' => 'Numbers', 'type' => 'events', 'args' => ['group' => 5, 'category' => 5, 'search' => 5, 'tag' => 5, 'max' => 3]]);

    $this->get('/live/widget/render?id=9')->assertOk()->assertSee('No events found.');
});

it('copes with a list where a number belongs', function (): void {
    widgetFixture();

    $this->get('/live/widget/render?max[]=3&max_days[]=5')->assertOk();
});
