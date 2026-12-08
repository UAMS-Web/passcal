<?php

/**
 * The LiveWhale v1 item shape: App\Services\Feeds\V1EventSerializer.
 */

declare(strict_types=1);

// cspell:ignore passcal rrule waitlist rdate BYDAY

use App\Models\Event;
use App\Models\EventInstance;
use App\Models\EventType;
use App\Models\Group;
use App\Models\Image;
use App\Models\Place;
use App\Models\Tag;
use App\Services\Feeds\V1EventSerializer;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo('2027-03-10 12:00:00');
});

/**
 * @param  array<string, mixed>  $event
 * @param  array<string, mixed>  $instance
 * @param  array<string, mixed>  $group
 */
function v1Instance(array $event = [], array $instance = [], array $group = []): EventInstance
{
    $attributes = array_merge(['name' => 'Owner', 'slug' => 'owner', 'timezone' => 'America/Chicago'], $group);
    $owner = Group::firstOrCreate(['slug' => $attributes['slug']], $attributes);
    $made = Event::create(array_merge([
        'group_id' => $owner->id, 'title' => 'Talk', 'status' => 'published', 'visibility' => 'public',
        'starts_at' => '2027-03-12 18:00:00', 'ends_at' => '2027-03-12 20:30:00', 'timezone' => 'America/Chicago', 'recurrence' => 'none',
    ], $event));

    return $made->instances()->create(array_merge(['starts_at' => $made->starts_at, 'ends_at' => $made->ends_at], $instance))->load('event.group', 'event.images', 'event.place', 'event.tags', 'event.types');
}

/** @return array<string, mixed> */
function v1Item(EventInstance $instance, ?CarbonImmutable $window = null): array
{
    return (new V1EventSerializer)->serialize($instance, $window);
}

it('serializes a fully described event', function (): void {
    $instance = v1Instance([
        'slug' => 'big-talk', 'description' => '<p>Words</p>', 'location_text' => 'Room 4', 'cost' => 'Free',
        'contact_name' => 'Ann', 'contact_email' => 'ann@uams.test', 'contact_phone' => '+1 (501) 555-0100',
        'is_starred' => true, 'is_online' => true, 'online_type' => 2, 'online_url' => 'https://meet.test/x',
        'online_button_label' => 'Join', 'online_instructions' => 'Mute',
        'has_registration' => true, 'registration_limit' => 40, 'has_wait_list' => true, 'wait_list_limit' => 5,
        'recurrence' => 'rrule', 'rrule' => 'FREQ=WEEKLY;INTERVAL=2;UNTIL=20270430T180000Z',
    ], ['lw_id' => 4242], ['public_name' => 'The Owner', 'lw_id' => 77]);
    $event = $instance->event;
    $event->place()->associate(Place::create(['title' => 'Hall', 'latitude' => 34.7, 'longitude' => -92.3, 'lw_id' => 55]))->save();
    $event->images()->attach(Image::create(['filename' => 'pic', 'extension' => 'png', 'alt' => 'A pic', 'caption' => 'Look']), ['position' => 1]);
    $event->types()->attach([
        EventType::create(['dimension' => 'type', 'title' => 'Talk'])->id,
        EventType::create(['dimension' => 'audience', 'title' => 'Staff'])->id,
        EventType::create(['dimension' => 'campus', 'title' => 'Main'])->id,
    ]);
    $event->tags()->attach([
        Tag::create(['title' => 'global'])->id,
        Tag::create(['title' => 'starred', 'is_starred' => true])->id,
        Tag::create(['title' => 'owned', 'group_id' => $event->group_id])->id,
    ]);
    $instance->load('event.images', 'event.place', 'event.tags', 'event.types');
    $url = url('/owner/event/4242-big-talk');

    // A decimal column comes back as text on MySQL and as a number on SQLite, so the values are compared loosely.
    expect(v1Item($instance))->toEqual([
        'id' => 4242, 'gid' => 77, 'group_title' => 'The Owner', 'title' => 'Talk', 'url' => $url,
        'date' => 'March 12', 'date_time' => '12:00pm - 2:30pm', 'date_utc' => '2027-03-12 18:00:00',
        'date_iso' => '2027-03-12T12:00:00-06:00', 'date_ts' => CarbonImmutable::parse('2027-03-12 18:00:00', 'UTC')->getTimestamp(),
        'tz_offset' => '-21600', 'timezone' => 'America/Chicago',
        'date2_time' => '2:30pm', 'date2_utc' => '2027-03-12 20:30:00', 'date2_iso' => '2027-03-12T14:30:00-06:00',
        'date2_ts' => CarbonImmutable::parse('2027-03-12 20:30:00', 'UTC')->getTimestamp(), 'tz2_offset' => '-21600',
        'is_all_day' => null, 'repeats' => 'every 2 weeks', 'repeats_until' => 'April 30',
        'repeats_start' => '2027-03-12 18:00:00', 'repeats_end' => '2027-04-30 18:00:00',
        'is_starred' => 1, 'is_canceled' => null, 'is_online' => 1, 'online_type' => 2, 'online_url' => 'https://meet.test/x',
        'online_button_label' => 'Join', 'online_instructions' => 'Mute', 'description' => '<p>Words</p>',
        'contact_info' => '<p>Ann<br /><a href="mailto:ann@uams.test">ann@uams.test</a><br /><a href="tel:+15015550100">+1 (501) 555-0100</a></p>',
        'cost' => 'Free', 'location' => 'Room 4', 'location_title' => 'Hall', 'location_latitude' => 34.7,
        'location_longitude' => -92.3, 'location_id' => 55,
        'thumbnail' => url('/live/image/gid/77/pic.png'), 'thumbnail_caption' => 'Look',
        'has_registration' => 1, 'registration_owner_email' => null, 'has_wait_list' => 1, 'registration_limit' => 40,
        'wait_list_limit' => 5, 'rsvp_total' => null, 'rsvp_waitlist_total' => null,
        'event_types' => ['Talk'], 'event_types_audience' => ['Staff'], 'event_types_campus' => ['Main'],
        'tags' => ['global', 'starred', 'owned'], 'tags_starred' => ['starred'], 'tags_global' => ['global', 'starred'],
        'last_editor' => null, 'last_modified' => present($event->updated_at)->getTimestamp(),
        'thumbnail:html' => "<picture>\n\t<img src=\"".e(url('/live/image/gid/77/pic.png'))."\" alt=\"A pic\" loading=\"lazy\"/>\n</picture>\n",
    ]);
});

it('says nothing for what an event leaves out', function (): void {
    $item = v1Item(v1Instance(['ends_at' => null]));

    expect($item)->toMatchArray([
        'date_time' => '12:00pm', 'date2_time' => null, 'date2_utc' => null, 'date2_iso' => null, 'date2_ts' => null,
        'tz2_offset' => null, 'repeats' => null, 'repeats_until' => null, 'repeats_end' => null, 'is_starred' => null,
        'is_online' => null, 'has_registration' => null, 'has_wait_list' => null, 'location_title' => null,
        'location_latitude' => null, 'location_longitude' => null, 'location_id' => null, 'thumbnail' => null,
        'thumbnail_caption' => null, 'thumbnail:html' => null, 'event_types' => null, 'event_types_audience' => null,
        'event_types_campus' => null, 'tags' => null, 'tags_starred' => null, 'tags_global' => null, 'contact_info' => null,
    ]);
});

it('numbers instances past the imported ids and falls back to the group row id', function (): void {
    $instance = v1Instance();
    $item = v1Item($instance);

    expect($item['id'])->toBe($instance->id + 10_000_000)
        ->and($item['gid'])->toBe($instance->event->group_id)
        ->and($item['group_title'])->toBe('Owner');
});

it('prints the public name of the group when there is one', function (): void {
    expect(v1Item(v1Instance(group: ['public_name' => 'Public']))['group_title'])->toBe('Public')
        ->and(v1Item(v1Instance(group: ['public_name' => '', 'slug' => 'other']))['group_title'])->toBe('Owner');
});

it('leaves the end times out of an all-day event', function (): void {
    $item = v1Item(v1Instance(['is_all_day' => true]));

    expect($item)->toMatchArray([
        'is_all_day' => 1, 'date_time' => null, 'date2_time' => null, 'date2_utc' => null, 'date2_iso' => null,
        'date2_ts' => null, 'tz2_offset' => null,
    ]);
});

it('skips the second time when it matches the first but keeps the second date', function (): void {
    $item = v1Item(v1Instance(['ends_at' => '2027-03-13 18:00:00']));

    expect($item)->toMatchArray(['date_time' => '12:00pm', 'date2_time' => null, 'date2_utc' => '2027-03-13 18:00:00']);
});

it('shows the offset of each end in force on its own date', function (): void {
    // Daylight time begins on March 14, 2027 at 02:00 in Chicago.
    $item = v1Item(v1Instance(['starts_at' => '2027-03-14 07:00:00', 'ends_at' => '2027-03-14 09:00:00']));

    expect($item)->toMatchArray(['tz_offset' => '-21600', 'tz2_offset' => '-18000']);
});

it('marks a canceled event or instance', function (): void {
    expect(v1Item(v1Instance())['is_canceled'])->toBeNull()
        ->and(v1Item(v1Instance(instance: ['is_canceled' => true]))['is_canceled'])->toBe(1)
        ->and(v1Item(v1Instance(['is_canceled' => true]))['is_canceled'])->toBe(1);
});

it('clamps a running multi-day event to the start of the window, and only then', function (array $event, bool $window, string $date): void {
    $item = v1Item(v1Instance($event), $window ? CarbonImmutable::parse('2027-03-10 06:00:00', 'UTC') : null);

    expect($item['date_utc'])->toBe($date);
})->with([
    'running' => [['starts_at' => '2027-03-01 18:00:00', 'ends_at' => '2027-03-30 18:00:00', 'is_multi_day' => true], true, '2027-03-10 06:00:00'],
    'not multi-day' => [['starts_at' => '2027-03-01 18:00:00', 'ends_at' => '2027-03-30 18:00:00', 'is_multi_day' => false], true, '2027-03-01 18:00:00'],
    'already over' => [['starts_at' => '2027-03-01 18:00:00', 'ends_at' => '2027-03-09 18:00:00', 'is_multi_day' => true], true, '2027-03-01 18:00:00'],
    'no end' => [['starts_at' => '2027-03-01 18:00:00', 'ends_at' => null, 'is_multi_day' => true], true, '2027-03-01 18:00:00'],
    'starts inside' => [['starts_at' => '2027-03-11 18:00:00', 'ends_at' => '2027-03-30 18:00:00', 'is_multi_day' => true], true, '2027-03-11 18:00:00'],
    'no window' => [['starts_at' => '2027-03-01 18:00:00', 'ends_at' => '2027-03-30 18:00:00', 'is_multi_day' => true], false, '2027-03-01 18:00:00'],
]);

it('puts the clamped date at midnight in the event zone', function (): void {
    $item = v1Item(
        v1Instance(['starts_at' => '2027-03-01 18:00:00', 'ends_at' => '2027-03-30 18:00:00', 'is_multi_day' => true]),
        CarbonImmutable::parse('2027-03-10 20:00:00', 'UTC'),
    );

    expect($item['date_iso'])->toBe('2027-03-10T00:00:00-06:00');
});

it('prints the year after the date unless it is this year', function (): void {
    $next = v1Item(v1Instance(['starts_at' => '2028-01-01 18:00:00', 'ends_at' => null]));
    $this_year = v1Item(v1Instance(['starts_at' => '2027-12-31 18:00:00', 'ends_at' => null]));

    expect($next['date'])->toBe('January 1<span class="lw_date_year">, 2028</span>')
        ->and($this_year['date'])->toBe('December 31');
});

it('reads the date in the zone of the event', function (): void {
    $item = v1Item(v1Instance(['starts_at' => '2027-03-13 04:00:00', 'ends_at' => null]));

    expect($item['date'])->toBe('March 12')
        ->and($item['date_time'])->toBe('10:00pm');
});

it('describes each kind of repeat', function (?string $rrule, string $recurrence, ?string $label): void {
    expect(v1Item(v1Instance(['recurrence' => $recurrence, 'rrule' => $rrule]))['repeats'])->toBe($label);
})->with([
    'none' => [null, 'none', null],
    'none with a rule' => ['FREQ=DAILY', 'none', null],
    'custom dates' => [null, 'rdate', 'custom dates'],
    'daily' => ['FREQ=DAILY', 'rrule', 'daily'],
    'every 2 days' => ['FREQ=DAILY;INTERVAL=2', 'rrule', 'every 2 days'],
    'every 3 days' => ['FREQ=DAILY;INTERVAL=3', 'rrule', 'every 3 days'],
    'interval 1 reads as plain' => ['FREQ=DAILY;INTERVAL=1', 'rrule', 'daily'],
    'weekdays' => ['FREQ=WEEKLY;BYDAY=MO,TU,WE,TH,FR', 'rrule', 'every weekday (Monday to Friday)'],
    'monday wednesday friday' => ['FREQ=WEEKLY;BYDAY=MO,WE,FR', 'rrule', 'every Monday, Wednesday and Friday'],
    'tuesday thursday' => ['FREQ=WEEKLY;INTERVAL=2;BYDAY=TU,TH', 'rrule', 'every Tuesday and Thursday'],
    'weekly' => ['FREQ=WEEKLY;BYDAY=SA', 'rrule', 'weekly'],
    'every 2 weeks' => ['FREQ=WEEKLY;INTERVAL=2', 'rrule', 'every 2 weeks'],
    'monthly' => ['FREQ=MONTHLY;BYDAY=-1FR', 'rrule', 'monthly'],
    'every 2 months' => ['FREQ=MONTHLY;INTERVAL=2', 'rrule', 'every 2 months'],
    'every 6 months' => ['FREQ=MONTHLY;INTERVAL=6', 'rrule', 'every 6 months'],
    'yearly' => ['FREQ=YEARLY', 'rrule', 'yearly'],
    'something else' => ['FREQ=HOURLY', 'rrule', 'repeats'],
    'no rule' => [null, 'rrule', 'repeats'],
]);

it('reads when a repeat ends from the rule, or else from the end of the event', function (): void {
    $until = v1Item(v1Instance(['recurrence' => 'rrule', 'rrule' => 'FREQ=DAILY;UNTIL=20271231T235959Z']));
    $open = v1Item(v1Instance(['recurrence' => 'rrule', 'rrule' => 'FREQ=DAILY']));
    $single = v1Item(v1Instance(['ends_at' => null]));

    expect($until['repeats_until'])->toBe('December 31')
        ->and($until['repeats_end'])->toBe('2027-12-31 23:59:59')
        ->and($open['repeats_until'])->toBeNull()
        ->and($open['repeats_end'])->toBe('2027-03-12 20:30:00')
        ->and($single['repeats_end'])->toBeNull();
});

it('shows the year of a repeat that ends in another one, in the event zone', function (): void {
    // 01:00 UTC on January 1, 2029 is still December 31 in Chicago.
    $item = v1Item(v1Instance(['recurrence' => 'rrule', 'rrule' => 'FREQ=DAILY;UNTIL=20290101T010000Z']));

    expect($item['repeats_until'])->toBe('December 31<span class="lw_date_year">, 2028</span>');
});

it('composes the contact from whichever fields are filled', function (array $fields, ?string $info): void {
    expect(v1Item(v1Instance($fields))['contact_info'])->toBe($info);
})->with([
    'name' => [['contact_name' => 'Ann & Bo'], '<p>Ann &amp; Bo</p>'],
    'email' => [['contact_email' => 'a&b@x.test'], '<p><a href="mailto:a&amp;b@x.test">a&amp;b@x.test</a></p>'],
    'phone' => [['contact_phone' => '(501) 555-0100 x2'], '<p><a href="tel:50155501002">(501) 555-0100 x2</a></p>'],
    'email and phone' => [['contact_email' => 'a@x.test', 'contact_phone' => '+15015550100'], '<p><a href="mailto:a@x.test">a@x.test</a><br /><a href="tel:+15015550100">+15015550100</a></p>'],
    'blank fields fall back to the old text' => [['contact_name' => '', 'contact_email' => null, 'contact_info' => '<p>Call us</p>'], '<p>Call us</p>'],
    'fields win over the old text' => [['contact_name' => 'Ann', 'contact_info' => '<p>Call us</p>'], '<p>Ann</p>'],
]);

it('links an event by its instance id, then its own LiveWhale id, then its row id', function (): void {
    $serializer = new V1EventSerializer;
    $instance = v1Instance(['title' => 'Big Talk!', 'lw_id' => 300], ['lw_id' => 200]);
    $plain = v1Instance(['title' => 'Plain One'], group: ['slug' => 'plain']);
    $event = $instance->event;

    expect($serializer->eventUrl($event, $instance))->toBe(url('/owner/event/200-big-talk'))
        ->and($serializer->eventUrl($event))->toBe(url('/owner/event/300-big-talk'))
        ->and($serializer->eventUrl($plain->event, $plain))->toBe(url('/plain/event/'.$plain->event->id.'-plain-one'))
        ->and($serializer->eventUrl($plain->event))->toBe(url('/plain/event/'.$plain->event->id.'-plain-one'));

    $plain->event->update(['slug' => 'custom']);

    expect($serializer->eventUrl(present($plain->event->fresh('group'))))->toBe(url('/plain/event/'.$plain->event->id.'-custom'));
});

it('describes the first image, and hides the text of a decorative one', function (): void {
    $instance = v1Instance();
    $instance->event->images()->attach([
        Image::create(['filename' => 'first', 'extension' => 'jpg', 'alt' => 'Alt <b>', 'caption' => '', 'is_decorative' => false])->id => ['position' => 1],
        Image::create(['filename' => 'second', 'extension' => 'png', 'alt' => 'Other', 'caption' => 'Other caption'])->id => ['position' => 2],
    ]);
    $instance->load('event.images');
    $item = v1Item($instance);

    expect($item['thumbnail_caption'])->toBe('Alt <b>')
        ->and($item['thumbnail'])->toEndWith('/first.jpg')
        ->and($item['thumbnail:html'])->toContain('alt="Alt &lt;b&gt;"');

    $instance->event->images()->firstOrFail()->update(['is_decorative' => true]);
    $instance->load('event.images');

    expect(v1Item($instance)['thumbnail:html'])->toContain('alt=""');
});

it('prefers the place LiveWhale id and falls back to its row id', function (): void {
    $instance = v1Instance();
    $place = Place::create(['title' => 'Hall']);
    $instance->event->update(['place_id' => $place->id]);
    $instance->load('event.place');

    expect(v1Item($instance)['location_id'])->toBe($place->id);
});
