<?php

declare(strict_types=1);

// `waitlist` is part of LiveWhale's `rsvp_waitlist_total` key.
// cspell:ignore waitlist

use App\Models\Event;
use App\Models\EventInstance;
use App\Models\Group;
use App\Services\Feeds\V1EventSerializer;
use App\Services\Feeds\V2EventSerializer;

/**
 * The LiveWhale v2 item shape: App\Services\Feeds\V2EventSerializer. The key
 * lists are the feed's public contract, so they are written out in full here.
 *
 * Accepted equivalent mutant, annotated in the class:
 * - Removing the `custom_fields` group: it unlocks nothing.
 */
const V2_CORE = [
    'id', 'gid', 'title', 'url', 'date', 'date_time', 'date_utc', 'date_iso', 'date_ts',
    'tz_offset', 'timezone', 'date2_time', 'date2_utc', 'date2_iso', 'date2_ts', 'tz2_offset',
    'is_all_day', 'repeats', 'repeats_until', 'repeats_start', 'repeats_end', 'is_starred',
    'is_canceled', 'is_online', 'online_type', 'online_url', 'online_button_label',
    'online_instructions', 'cost',
];

const V2_ALL = [
    'id', 'gid', 'group_title', 'title', 'url', 'date', 'date_time', 'date_utc', 'date_iso',
    'date_ts', 'tz_offset', 'timezone', 'date2_time', 'date2_utc', 'date2_iso', 'date2_ts',
    'tz2_offset', 'is_all_day', 'repeats', 'repeats_until', 'repeats_start', 'repeats_end',
    'is_starred', 'is_canceled', 'is_online', 'online_type', 'online_url',
    'online_button_label', 'online_instructions', 'summary', 'description', 'contact_info', 'cost',
    'location', 'location_title', 'location_latitude', 'location_longitude', 'location_id',
    'thumbnail', 'thumbnail_caption', 'has_registration', 'registration_owner_email',
    'has_wait_list', 'registration_limit', 'wait_list_limit', 'rsvp_total',
    'rsvp_waitlist_total', 'event_types', 'event_types_audience', 'event_types_campus',
    'tags', 'tags_starred', 'tags_global', 'last_editor', 'last_modified',
];

/** @param array<string, string> $attributes */
function v2Instance(?string $endsAt = '2027-01-05 19:00:00', array $attributes = []): EventInstance
{
    $group = Group::firstOrCreate(['slug' => 'g'], ['name' => 'G', 'timezone' => 'America/Chicago']);
    $event = Event::create([
        'group_id' => $group->id, 'title' => 'T', 'status' => 'published', 'timezone' => 'America/Chicago',
        'starts_at' => '2027-01-05 18:00:00', 'ends_at' => $endsAt,
        ...$attributes,
    ]);

    return $event->instances()->create(['starts_at' => $event->starts_at, 'ends_at' => $endsAt]);
}

/**
 * @param  list<string>  $fields
 * @return array<string, mixed>
 */
function v2Item(array $fields, ?string $endsAt = '2027-01-05 19:00:00'): array
{
    return app(V2EventSerializer::class)->serialize(v2Instance($endsAt), $fields);
}

it('advertises the field groups a caller can ask for', function (): void {
    $this->get('/live/json/v2/events')->assertOk()->assertJsonPath('meta.supported_fields', [
        'event_types', 'location', 'tags', 'image', 'summary', 'description',
        'contact_info', 'registration', 'last_modified', 'group_title', 'custom_fields',
    ]);
});

it('gives the core keys when no group is asked for', function (): void {
    expect(array_keys(v2Item([])))->toBe(V2_CORE);
});

it('gives every key in feed order for all', function (): void {
    expect(array_keys(v2Item(['all'])))->toBe(V2_ALL);
});

it('adds only the keys of a requested group', function (string $group, array $added): void {
    expect(array_values(array_diff(array_keys(v2Item([$group])), V2_CORE)))->toBe($added);
})->with([
    ['summary', ['summary']],
    ['contact_info', ['contact_info']],
    ['location', ['location', 'location_title', 'location_latitude', 'location_longitude', 'location_id']],
    ['custom_fields', []],
    ['unknown', []],
]);

it('gives the offsets as whole numbers, and none for an event without an end', function (): void {
    $item = v2Item([]);

    expect($item['tz_offset'])->toBe(-21600)
        ->and($item['tz2_offset'])->toBe(-21600)
        ->and(v2Item([], null)['tz2_offset'])->toBeNull();
});

it('gives the summary as an HTML fragment, like the LiveWhale feed', function (?string $stored, ?string $expected): void {
    $attributes = $stored === null ? [] : ['summary' => $stored];
    $instance = v2Instance(attributes: $attributes);

    foreach (['summary', 'all'] as $field) {
        $item = app(V2EventSerializer::class)->serialize($instance, [$field]);

        expect($item)->toHaveKey('summary')
            ->and($item['summary'])->toBe($expected);
    }
})->with([
    'none' => [null, null],
    'blank' => ['  ', null],
    'plain text from the editor' => ['Lunch & learn: ages < 5 "free"', '<p>Lunch &amp; learn: ages &lt; 5 &quot;free&quot;</p>'],
    'plain text that already holds an entity' => ['Q&amp;A', '<p>Q&amp;A</p>'],
    'plain text ending in a bare angle bracket' => ['Ages <', '<p>Ages &lt;</p>'],
    'plain text over two lines' => ["One\nTwo", "<p>One<br />\nTwo</p>"],
    'imported opening tag alone' => ['a<br>b', 'a<br>b'],
    'imported opening tag in capitals' => ['a<BR>b', 'a<BR>b'],
    'imported HTML that starts with text' => ['Join <STRONG>us</STRONG>', 'Join <STRONG>us</STRONG>'],
    'imported stray closing tag' => ['a</p>', 'a</p>'],
    'imported comment' => ['<!-- x -->a', '<!-- x -->a'],
    'imported HTML' => ['<p>Join <a href="mailto:a@uams.edu">us</a></p>', '<p>Join <a href="mailto:a@uams.edu">us</a></p>'],
]);

it('gives the contact info for contact_info and all', function (string $field): void {
    $instance = v2Instance(attributes: ['contact_name' => 'Pat']);

    expect(app(V2EventSerializer::class)->serialize($instance, [$field])['contact_info'])->toBe('<p>Pat</p>');
})->with(['contact_info', 'all']);

it('leaves the v1 keys as they were', function (): void {
    $item = app(V1EventSerializer::class)->serialize(v2Instance(attributes: ['summary' => 'S']));

    expect(array_keys($item))->toBe([
        'id', 'gid', 'group_title', 'title', 'url', 'date', 'date_time', 'date_utc', 'date_iso',
        'date_ts', 'tz_offset', 'timezone', 'date2_time', 'date2_utc', 'date2_iso', 'date2_ts',
        'tz2_offset', 'is_all_day', 'repeats', 'repeats_until', 'repeats_start', 'repeats_end',
        'is_starred', 'is_canceled', 'is_online', 'online_type', 'online_url',
        'online_button_label', 'online_instructions', 'description', 'contact_info', 'cost',
        'location', 'location_title', 'location_latitude', 'location_longitude', 'location_id',
        'thumbnail', 'thumbnail_caption', 'has_registration', 'registration_owner_email',
        'has_wait_list', 'registration_limit', 'wait_list_limit', 'rsvp_total',
        'rsvp_waitlist_total', 'event_types', 'event_types_audience', 'event_types_campus',
        'tags', 'tags_starred', 'tags_global', 'last_editor', 'last_modified', 'thumbnail:html',
    ]);
});

it('serves summary and contact_info to a v2 request that asks for them', function (): void {
    $this->travelTo('2027-01-04 12:00:00');
    v2Instance(attributes: ['summary' => 'Teaser', 'contact_name' => 'Pat']);

    /** @var array<string, mixed> $item */
    $item = $this->get('/live/json/v2/events/response_fields/summary,contact_info')->assertOk()->json('data.0');

    expect($item['summary'])->toBe('<p>Teaser</p>')
        ->and($item['contact_info'])->toBe('<p>Pat</p>');
});
