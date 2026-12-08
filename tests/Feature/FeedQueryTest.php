<?php

/**
 * The LiveWhale feed-URL grammar: App\Services\Feeds\FeedQuery.
 */

declare(strict_types=1);

// cspell:ignore passcal

use App\Models\Event;
use App\Models\EventInstance;
use App\Models\EventType;
use App\Models\Group;
use App\Models\Image;
use App\Models\Place;
use App\Models\Tag;
use App\Services\Feeds\FeedQuery;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo('2027-03-10 12:00:00');
});

/**
 * @param  array<string, mixed>  $attributes
 * @param  array<string, mixed>  $instance
 */
function queryEvent(string $title, array $attributes = [], array $instance = []): Event
{
    $group = isset($attributes['group']) ? narrowTo($attributes['group'], Group::class) : Group::firstOrCreate(['slug' => 'g'], ['name' => 'G', 'timezone' => 'America/Chicago']);
    unset($attributes['group']);

    $event = Event::create(array_merge([
        'group_id' => $group->id, 'title' => $title, 'status' => 'published', 'visibility' => 'public',
        'starts_at' => '2027-03-12 18:00:00', 'ends_at' => '2027-03-12 19:00:00', 'timezone' => 'America/Chicago', 'recurrence' => 'none',
    ], $attributes));

    $event->instances()->create(array_merge(['starts_at' => $event->starts_at, 'ends_at' => $event->ends_at], $instance));

    return $event;
}

/** @return array<int, string> */
function queryTitles(string $path): array
{
    return (new FeedQuery)->build($path)->get()->map(fn (EventInstance $i): string => $i->event->title)->all();
}

it('reads a path as pairs of a name and a value', function (): void {
    $segments = (new FeedQuery)->parseSegments('/GROUP/Get%20Healthy/Tag/a%2Fb/tag/c/dangling/');

    expect($segments)->toBe(['group' => ['Get Healthy'], 'tag' => ['a/b', 'c']]);
});

it('skips empty segments and an unpaired last one', function (): void {
    expect((new FeedQuery)->parseSegments('a//b/c'))->toBe(['a' => ['b']])
        ->and((new FeedQuery)->parseSegments('a/b/c/d/e'))->toBe(['a' => ['b'], 'c' => ['d']])
        ->and((new FeedQuery)->parseSegments(''))->toBe([])
        ->and((new FeedQuery)->parseSegments('0/0'))->toBe(['0' => ['0']]);
});

it('starts at 100 results and never goes past 1000', function (): void {
    $query = new FeedQuery;

    expect($query->max)->toBe(100)
        ->and(FeedQuery::MAX_CAP)->toBe(1000);

    foreach (['max/5000' => 1000, 'max/1000' => 1000, 'max/999' => 999, 'max/5' => 5, 'max/0' => 100, 'max/many' => 100, '' => 100] as $path => $expected) {
        $query = new FeedQuery;
        $builder = $query->build($path);

        expect($query->max)->toBe($expected)
            ->and($builder->toBase()->limit)->toBe($expected);
    }
});

it('limits the results to the maximum', function (): void {
    foreach (['One', 'Two', 'Three'] as $i => $title) {
        queryEvent($title, ['starts_at' => '2027-03-12 1'.$i.':00:00', 'ends_at' => null]);
    }

    expect(queryTitles('max/2'))->toBe(['One', 'Two']);
});

it('loads what the feeds print along with each instance', function (): void {
    $loads = array_keys((new FeedQuery)->build('')->getEagerLoads());
    sort($loads);

    expect($loads)->toBe(['event', 'event.group', 'event.images', 'event.place', 'event.tags', 'event.types']);
});

it('lists orders by start and hides what is not published and public', function (): void {
    queryEvent('Later', ['starts_at' => '2027-03-14 18:00:00']);
    queryEvent('Sooner', ['starts_at' => '2027-03-11 18:00:00']);
    queryEvent('Draft', ['status' => 'draft']);
    queryEvent('Pending', ['status' => 'pending']);
    queryEvent('Private', ['visibility' => 'sso']);

    expect(queryTitles(''))->toBe(['Sooner', 'Later']);
});

it('starts at the beginning of today in the calendar zone', function (): void {
    // 2027-03-10 12:00 UTC is 06:00 in Chicago, so the day began at 06:00 UTC.
    queryEvent('Before', ['starts_at' => '2027-03-10 05:59:00', 'ends_at' => null]);
    queryEvent('At the start', ['starts_at' => '2027-03-10 06:00:00', 'ends_at' => null]);
    $query = new FeedQuery;

    expect(queryTitles(''))->toBe(['At the start']);

    $query->build('');

    expect($query->windowStart?->toIso8601String())->toBe('2027-03-10T00:00:00-06:00');
});

it('starts at the date given, in the calendar zone', function (): void {
    queryEvent('Before', ['starts_at' => '2027-03-14 05:59:00', 'ends_at' => null]);
    queryEvent('After', ['starts_at' => '2027-03-14 06:00:00', 'ends_at' => null]);
    $query = new FeedQuery;
    $query->build('start_date/2027-03-14');

    expect(queryTitles('start_date/2027-03-14'))->toBe(['After'])
        ->and($query->windowStart?->toIso8601String())->toBe('2027-03-14T00:00:00-06:00');
});

it('reads a relative start and ignores one that is not a date', function (): void {
    queryEvent('Soon', ['starts_at' => '2027-03-10 13:00:00', 'ends_at' => null]);
    queryEvent('Earlier', ['starts_at' => '2027-03-10 08:00:00', 'ends_at' => null]);

    expect(queryTitles('start_date/%2B1%20hour'))->toBe(['Soon'])
        ->and(queryTitles('start_date/not-a-date'))->toBe(['Earlier', 'Soon'])
        ->and(queryTitles('start_date/'))->toBe(['Earlier', 'Soon']);
});

it('keeps a multi-day event that started before the window and is still running', function (): void {
    queryEvent('Month', ['starts_at' => '2027-03-01 18:00:00', 'ends_at' => '2027-03-30 18:00:00', 'is_multi_day' => true]);
    queryEvent('Over', ['starts_at' => '2027-03-01 18:00:00', 'ends_at' => '2027-03-09 18:00:00', 'is_multi_day' => true]);
    queryEvent('Single', ['starts_at' => '2027-03-09 18:00:00', 'ends_at' => '2027-03-11 18:00:00', 'is_multi_day' => false]);
    queryEvent('Open ended', ['starts_at' => '2027-03-01 18:00:00', 'ends_at' => null, 'is_multi_day' => true]);

    expect(queryTitles(''))->toBe(['Month']);
});

it('ends on the last moment of the date given, in the calendar zone', function (): void {
    // 22:00 on March 12 in Chicago is 04:00 UTC on March 13.
    queryEvent('That evening', ['starts_at' => '2027-03-13 04:00:00', 'ends_at' => null]);
    queryEvent('Next day', ['starts_at' => '2027-03-13 06:00:00', 'ends_at' => null]);
    queryEvent('Midday', ['starts_at' => '2027-03-12 18:00:00', 'ends_at' => null]);

    expect(queryTitles('end_date/2027-03-12'))->toBe(['Midday', 'That evening'])
        ->and(queryTitles('end_date/not-a-date'))->toBe(['Midday', 'That evening', 'Next day']);
});

it('stops at the end of today when only today is asked for', function (): void {
    date_default_timezone_set('America/Chicago');

    try {
        $this->travelTo(CarbonImmutable::parse('2027-03-10 12:00:00', 'UTC'));
        // The day ends at 05:59:59 UTC on March 11 in Chicago.
        queryEvent('This evening', ['starts_at' => '2027-03-11 05:00:00', 'ends_at' => null]);
        queryEvent('Tomorrow', ['starts_at' => '2027-03-11 06:00:00', 'ends_at' => null]);

        expect(queryTitles('only_today/true'))->toBe(['This evening'])
            ->and(queryTitles('only_today/false'))->toBe(['This evening', 'Tomorrow'])
            ->and(queryTitles(''))->toBe(['This evening', 'Tomorrow']);
    } finally {
        date_default_timezone_set('UTC');
    }
});

it('filters by group name, public name or slug, and every group named must match', function (): void {
    $care = Group::create(['name' => 'Care Team', 'public_name' => 'The Care Team', 'slug' => 'care', 'timezone' => 'UTC']);
    queryEvent('Care event', ['group' => $care]);
    queryEvent('Other event');

    expect(queryTitles('group/Care%20Team'))->toBe(['Care event'])
        ->and(queryTitles('group/The%20Care%20Team'))->toBe(['Care event'])
        ->and(queryTitles('group/care'))->toBe(['Care event'])
        ->and(queryTitles('group/nobody'))->toBe([])
        ->and(queryTitles('group/care/group/g'))->toBe([]);
});

it('leaves out the groups to exclude, by name or public name', function (): void {
    $care = Group::create(['name' => 'Care Team', 'public_name' => 'The Care Team', 'slug' => 'care', 'timezone' => 'UTC']);
    queryEvent('Care event', ['group' => $care]);
    queryEvent('Other event');

    expect(queryTitles('exclude_group/Care%20Team'))->toBe(['Other event'])
        ->and(queryTitles('exclude_group/The%20Care%20Team'))->toBe(['Other event'])
        ->and(queryTitles('exclude_group/nobody'))->toBe(['Care event', 'Other event']);
});

/** @return array<string, Tag> */
function queryTagged(): array
{
    $tags = ['a' => Tag::create(['title' => 'a']), 'b' => Tag::create(['title' => 'b'])];
    queryEvent('Has a', ['starts_at' => '2027-03-12 10:00:00'])->tags()->attach($tags['a']);
    queryEvent('Has b', ['starts_at' => '2027-03-12 11:00:00'])->tags()->attach($tags['b']);
    queryEvent('Has both', ['starts_at' => '2027-03-12 12:00:00'])->tags()->attach($tags);
    queryEvent('Has none', ['starts_at' => '2027-03-12 13:00:00']);

    return $tags;
}

it('wants every tag named unless any is asked for', function (): void {
    queryTagged();

    expect(queryTitles('tag/a'))->toBe(['Has a', 'Has both'])
        ->and(queryTitles('tag/a/tag/b'))->toBe(['Has both'])
        ->and(queryTitles('tag/a/tag/b/tag_mode/all'))->toBe(['Has both'])
        ->and(queryTitles('tag/a/tag/b/tag_mode/any'))->toBe(['Has a', 'Has b', 'Has both'])
        ->and(queryTitles('tag/a/tag_mode/any'))->toBe(['Has a', 'Has both'])
        ->and(queryTitles('tag/none'))->toBe([]);
});

it('leaves out events carrying a tag to exclude', function (): void {
    queryTagged();

    expect(queryTitles('exclude_tag/a'))->toBe(['Has b', 'Has none'])
        ->and(queryTitles('exclude_tag/a/exclude_tag/b'))->toBe(['Has none']);
});

it('filters by category, audience and campus, each in its own dimension', function (): void {
    foreach (['type' => 'Type', 'audience' => 'Audience', 'campus' => 'Campus'] as $dimension => $title) {
        queryEvent($title.' event')->types()->attach(EventType::create(['dimension' => $dimension, 'title' => 'Shared']));
    }
    queryEvent('Nothing');

    expect(queryTitles('category/Shared'))->toBe(['Type event'])
        ->and(queryTitles('audience/Shared'))->toBe(['Audience event'])
        ->and(queryTitles('campus/Shared'))->toBe(['Campus event'])
        ->and(queryTitles('category/Missing'))->toBe([]);
});

it('keeps only starred events when asked', function (): void {
    queryEvent('Starred', ['is_starred' => true]);
    queryEvent('Plain', ['is_starred' => false]);

    expect(queryTitles('only_starred/true'))->toBe(['Starred'])
        ->and(queryTitles('only_starred/yes'))->toBe(['Starred'])
        ->and(queryTitles('only_starred/false'))->toHaveCount(2)
        ->and(queryTitles(''))->toHaveCount(2);
});

it('keeps only canceled instances when asked', function (): void {
    queryEvent('Called off', [], ['is_canceled' => true]);
    queryEvent('Going ahead');

    expect(queryTitles('only_canceled/true'))->toBe(['Called off'])
        ->and(queryTitles(''))->toHaveCount(2);
});

it('keeps only events with an image when asked', function (): void {
    queryEvent('Pictured')->images()->attach(Image::create(['filename' => 'a.png', 'alt' => 'A']), ['position' => 1]);
    queryEvent('Bare');

    expect(queryTitles('require_image/true'))->toBe(['Pictured'])
        ->and(queryTitles(''))->toHaveCount(2);
});

it('keeps only events with a place or a written location when asked', function (): void {
    queryEvent('At a place', ['place_id' => Place::create(['title' => 'Hall'])->id]);
    queryEvent('Written', ['location_text' => 'Room 4']);
    queryEvent('Nowhere');

    expect(queryTitles('has_location/true'))->toBe(['At a place', 'Written'])
        ->and(queryTitles(''))->toHaveCount(3);
});

it('searches titles and descriptions', function (): void {
    queryEvent('Yoga class', ['description' => '<p>Stretch</p>']);
    queryEvent('Lecture', ['description' => '<p>About yoga history</p>']);
    queryEvent('Dinner', ['description' => '<p>Food</p>']);

    expect(queryTitles('search/yoga'))->toBe(['Yoga class', 'Lecture'])
        ->and(queryTitles('search/Stretch'))->toBe(['Yoga class'])
        ->and(queryTitles('search/oga%20his'))->toBe(['Lecture'])
        ->and(queryTitles(''))->toHaveCount(3);
});

it('finds one instance by its LiveWhale id or its own id', function (): void {
    $first = queryEvent('First', ['starts_at' => '2027-03-12 10:00:00']);
    $second = queryEvent('Second', ['starts_at' => '2027-03-12 11:00:00']);
    $first->instances()->update(['lw_id' => 9000]);
    $secondInstance = $second->instances()->sole();

    expect(queryTitles('id/9000'))->toBe(['First'])
        ->and(queryTitles('id/'.$secondInstance->id))->toBe(['Second'])
        ->and(queryTitles('id/777777'))->toBe([])
        ->and(queryTitles(''))->toHaveCount(2);
});
