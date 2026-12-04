<?php

declare(strict_types=1);

use App\Models\Event;
use App\Models\EventInstance;
use App\Models\Group;
use App\Services\Feeds\V2EventSerializer;

/**
 * The LiveWhale v2 item shape: App\Services\Feeds\V2EventSerializer. The key
 * lists are the feed's public contract, so they are written out in full here.
 *
 * Accepted equivalent mutants, each annotated in the class:
 * - Removing the `custom_fields` group: it unlocks nothing.
 * - The `summary` and `contact_info` entries are annotated too, but only
 *   because the feed drops those fields (#102); they are not equivalents.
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
    'online_button_label', 'online_instructions', 'description', 'cost',
    'location', 'location_title', 'location_latitude', 'location_longitude', 'location_id',
    'thumbnail', 'thumbnail_caption', 'has_registration', 'registration_owner_email',
    'has_wait_list', 'registration_limit', 'wait_list_limit', 'rsvp_total',
    'rsvp_waitlist_total', 'event_types', 'event_types_audience', 'event_types_campus',
    'tags', 'tags_starred', 'tags_global', 'last_editor', 'last_modified',
];

function v2Instance(?string $endsAt = '2027-01-05 19:00:00'): EventInstance
{
    $group = Group::firstOrCreate(['slug' => 'g'], ['name' => 'G', 'timezone' => 'America/Chicago']);
    $event = Event::create([
        'group_id' => $group->id, 'title' => 'T', 'status' => 'published', 'timezone' => 'America/Chicago',
        'starts_at' => '2027-01-05 18:00:00', 'ends_at' => $endsAt,
    ]);

    return $event->instances()->create(['starts_at' => $event->starts_at, 'ends_at' => $endsAt]);
}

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
    // Advertised, but the v1 item has no summary to pass on (#102).
    ['summary', []],
    // Advertised, but missing from the key order (#102).
    ['contact_info', []],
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
