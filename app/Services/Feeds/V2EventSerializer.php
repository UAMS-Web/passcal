<?php

declare(strict_types=1);

// `waitlist` is part of LiveWhale's `rsvp_waitlist_total` key.
// cspell:ignore waitlist

namespace App\Services\Feeds;

use App\Models\EventInstance;
use Carbon\CarbonImmutable;

/**
 * LiveWhale JSON API v2 item shape: the v1 fields regrouped behind
 * `response_fields` opt-ins, with v2's own quirks (tz_offset is an int,
 * no thumbnail:html). Field groups and key order mirrored from live
 * calendar.uams.edu/live/json/v2/events output.
 */
class V2EventSerializer
{
    public const SUPPORTED_FIELDS = [
        'event_types', 'location', 'tags', 'image', 'summary', 'description',
        'contact_info', 'registration', 'last_modified', 'group_title', 'custom_fields',
    ];

    /** Field group → v1 keys it unlocks, in v2's key order. */
    private const array GROUPS = [
        'group_title' => ['group_title'],
        'summary' => ['summary'],
        'description' => ['description'],
        'contact_info' => ['contact_info'],
        'location' => ['location', 'location_title', 'location_latitude', 'location_longitude', 'location_id'],
        'image' => ['thumbnail', 'thumbnail_caption'],
        'registration' => ['has_registration', 'registration_owner_email', 'has_wait_list', 'registration_limit', 'wait_list_limit', 'rsvp_total', 'rsvp_waitlist_total'],
        'event_types' => ['event_types', 'event_types_audience', 'event_types_campus'],
        'tags' => ['tags', 'tags_starred', 'tags_global'],
        'last_modified' => ['last_editor', 'last_modified'],
        // A group that unlocks nothing reads the same as an unknown one.
        // @pest-mutate-ignore: RemoveArrayItem
        'custom_fields' => [],
    ];

    private const array CORE = [
        'id', 'gid', 'title', 'url', 'date', 'date_time', 'date_utc', 'date_iso', 'date_ts',
        'tz_offset', 'timezone', 'date2_time', 'date2_utc', 'date2_iso', 'date2_ts', 'tz2_offset',
        'is_all_day', 'repeats', 'repeats_until', 'repeats_start', 'repeats_end', 'is_starred',
        'is_canceled', 'is_online', 'online_type', 'online_url', 'online_button_label',
        'online_instructions', 'cost',
    ];

    /** Key order in the full ("all") response, mirrored from live output. */
    private const array FULL_ORDER = [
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

    public function __construct(private readonly V1EventSerializer $v1) {}

    /**
     * @param  list<string>  $responseFields  requested field groups, or ['all']
     * @return array<string, mixed>
     */
    public function serialize(EventInstance $instance, array $responseFields, ?CarbonImmutable $windowStart = null): array
    {
        $full = $this->v1->serialize($instance, $windowStart);
        $full['tz_offset'] = (int) $full['tz_offset'];
        $full['tz2_offset'] = $full['tz2_offset'] === null ? null : (int) $full['tz2_offset'];
        unset($full['thumbnail:html']);
        // Not a v1 key, so it is added here rather than in V1EventSerializer.
        $full['summary'] = $this->summaryHtml($instance->event->summary);

        $allowed = self::CORE;
        $groups = in_array('all', $responseFields, true) ? array_keys(self::GROUPS) : $responseFields;
        foreach ($groups as $group) {
            $allowed = array_merge($allowed, self::GROUPS[$group] ?? []);
        }

        $allowed = array_flip($allowed);

        $out = [];
        foreach (self::FULL_ORDER as $key) {
            if (isset($allowed[$key]) && array_key_exists($key, $full)) {
                $out[$key] = $full[$key];
            }
        }

        return $out;
    }

    /**
     * LiveWhale v2 serves the summary as an HTML fragment, or null. Imported
     * summaries are already HTML; the editor saves plain text with the tags
     * stripped, which is escaped, keeps its line breaks and is wrapped here.
     */
    private function summaryHtml(?string $summary): ?string
    {
        if (blank($summary)) {
            return null;
        }

        // A tag opens with `<` and a letter, `/` or `!`. A bare `<` is text.
        if (preg_match('#<[a-z/!]#i', $summary) === 1) {
            return $summary;
        }

        return '<p>'.nl2br(e($summary, false)).'</p>';
    }
}
