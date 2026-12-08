<?php

declare(strict_types=1);

// cspell:ignore waitlist rdate rrule byday

namespace App\Services\Feeds;

use App\Models\Event;
use App\Models\EventInstance;
use App\Models\Image;
use Carbon\CarbonImmutable;

/**
 * Serializes an EventInstance to LiveWhale's v1 JSON shape — field names, value
 * formats, and quirks mirrored from live calendar.uams.edu output (booleans are
 * 1/null, dates appear in four redundant formats, repeats is a human string,
 * year suffixes are wrapped in <span class="lw_date_year">).
 */
class V1EventSerializer
{
    /** Offset added to PassCal-native instance ids so they never collide with LiveWhale ids. */
    private const int ID_OFFSET = 10_000_000;

    /** @return array{tz_offset: string, tz2_offset: string|null, ...<string, mixed>} */
    public function serialize(EventInstance $instance, ?CarbonImmutable $windowStart = null): array
    {
        $event = $instance->event;
        $tz = $event->timezone;
        $start = CarbonImmutable::parse($instance->starts_at, 'UTC')->setTimezone($tz);
        $end = $instance->ends_at ? CarbonImmutable::parse($instance->ends_at, 'UTC')->setTimezone($tz) : null;

        // LiveWhale behavior: an ongoing multi-day event (June 1-30, queried on
        // June 12) is reported with its date clamped to the window start.
        if ($windowStart instanceof CarbonImmutable && $event->is_multi_day && $start->lt($windowStart) && $end?->gte($windowStart)) {
            $start = $windowStart->setTimezone($tz)->startOfDay();
        }

        $allDay = $event->is_all_day;
        $image = $event->images->first();
        $gid = $event->group->lw_id ?? $event->group_id;

        return [
            'id' => $instance->lw_id ?? $instance->id + self::ID_OFFSET,
            'gid' => $gid,
            'group_title' => $event->group->public_name ?: $event->group->name,
            'title' => $event->title,
            'url' => $this->eventUrl($event, $instance),
            'date' => $this->displayDate($start),
            'date_time' => $allDay ? null : $this->displayTimeRange($start, $end),
            'date_utc' => $start->utc()->format('Y-m-d H:i:s'),
            'date_iso' => $start->format('Y-m-d\TH:i:sP'),
            'date_ts' => $start->getTimestamp(),
            'tz_offset' => (string) ($start->utcOffset() * 60),
            'timezone' => $tz,
            'date2_time' => ($allDay || ! $end instanceof CarbonImmutable || $end->format('g:ia') === $start->format('g:ia')) ? null : $end->format('g:ia'),
            'date2_utc' => ($allDay || ! $end instanceof CarbonImmutable) ? null : $end->utc()->format('Y-m-d H:i:s'),
            'date2_iso' => ($allDay || ! $end instanceof CarbonImmutable) ? null : $end->format('Y-m-d\TH:i:sP'),
            'date2_ts' => ($allDay || ! $end instanceof CarbonImmutable) ? null : $end->getTimestamp(),
            'tz2_offset' => ($allDay || ! $end instanceof CarbonImmutable) ? null : (string) ($end->utcOffset() * 60),
            'is_all_day' => $this->bool($allDay),
            'repeats' => $this->repeatsLabel($event),
            'repeats_until' => $this->repeatsUntil($event),
            'repeats_start' => CarbonImmutable::parse($event->starts_at, 'UTC')->format('Y-m-d H:i:s'),
            'repeats_end' => $this->repeatsEnd($event),
            'is_starred' => $this->bool($event->is_starred),
            'is_canceled' => $this->bool($instance->is_canceled || $event->is_canceled),
            'is_online' => $this->bool($event->is_online),
            'online_type' => $event->online_type,
            'online_url' => $event->online_url,
            'online_button_label' => $event->online_button_label,
            'online_instructions' => $event->online_instructions,
            'description' => $event->description,
            'contact_info' => $this->contactInfo($event),
            'cost' => $event->cost,
            'location' => $event->location_text,
            'location_title' => $event->place?->title,
            'location_latitude' => $event->place?->latitude,
            'location_longitude' => $event->place?->longitude,
            'location_id' => $event->place->lw_id ?? $event->place?->id,
            'thumbnail' => $image ? $this->imageUrl($image, $gid) : null,
            'thumbnail_caption' => $image?->caption ?: $image?->alt,
            'has_registration' => $this->bool($event->has_registration),
            'registration_owner_email' => null,
            'has_wait_list' => $this->bool($event->has_wait_list),
            'registration_limit' => $event->registration_limit,
            'wait_list_limit' => $event->wait_list_limit,
            'rsvp_total' => null,
            'rsvp_waitlist_total' => null,
            'event_types' => $this->titles($event, 'type'),
            'event_types_audience' => $this->titles($event, 'audience'),
            'event_types_campus' => $this->titles($event, 'campus'),
            'tags' => $event->tags->pluck('title')->all() ?: null,
            'tags_starred' => $event->tags->where('is_starred', true)->pluck('title')->values()->all() ?: null,
            'tags_global' => $event->tags->whereNull('group_id')->pluck('title')->values()->all() ?: null,
            'last_editor' => null,
            // A saved event always has a modified time, so the operator never matters.
            // @pest-mutate-ignore: RemoveNullSafeOperator
            'last_modified' => $event->updated_at?->getTimestamp(),
            'thumbnail:html' => $image ? $this->thumbnailHtml($image, $gid) : null,
        ];
    }

    private function bool(mixed $value): ?int
    {
        return $value ? 1 : null;
    }

    /** Structured contact fields compose to an HTML fragment; legacy imported HTML passes through. */
    private function contactInfo(Event $event): ?string
    {
        $parts = array_filter([
            filled($event->contact_name) ? e($event->contact_name) : null,
            filled($event->contact_email) ? '<a href="mailto:'.e($event->contact_email).'">'.e($event->contact_email).'</a>' : null,
            filled($event->contact_phone) ? '<a href="tel:'.e(preg_replace('/[^+\d]/', '', $event->contact_phone)).'">'.e($event->contact_phone).'</a>' : null,
        ]);

        if ($parts !== []) {
            return '<p>'.implode('<br />', $parts).'</p>';
        }

        return $event->contact_info;
    }

    public function eventUrl(Event $event, ?EventInstance $instance = null): string
    {
        $id = $instance->lw_id ?? $event->lw_id ?? $event->id;
        $slug = $event->slug ?: str($event->title)->slug();

        return url("/{$event->group->slug}/event/{$id}-{$slug}");
    }

    /** "June 12" or "January 1<span class=\"lw_date_year\">, 2027</span>" */
    private function displayDate(CarbonImmutable $local): string
    {
        $date = $local->format('F j');
        if (! $local->isCurrentYear()) {
            $date .= '<span class="lw_date_year">, '.$local->year.'</span>';
        }

        return $date;
    }

    /** "11:00am - 2:00pm", "11:00am" */
    private function displayTimeRange(CarbonImmutable $start, ?CarbonImmutable $end): string
    {
        $s = $start->format('g:ia');
        if ($end instanceof CarbonImmutable && $end->format('g:ia') !== $s) {
            return $s.' - '.$end->format('g:ia');
        }

        return $s;
    }

    /** Human label like LiveWhale's: "every weekday (Monday to Friday)", "weekly", … */
    private function repeatsLabel(Event $event): ?string
    {
        if ($event->recurrence === 'none') {
            return null;
        }

        if ($event->recurrence === 'rdate') {
            return 'custom dates';
        }

        // Any default without FREQ reads as an unknown repeat.
        // @pest-mutate-ignore: EmptyStringToNotEmpty
        $rrule = $event->rrule ?? '';
        // The interval is only compared with 1 and printed, so the cast and the default of 1 or 0 read the same.
        // @pest-mutate-ignore: RemoveIntegerCast, DecrementInteger
        $interval = preg_match('/INTERVAL=(\d+)/', $rrule, $m) ? (int) $m[1] : 1;
        $byday = preg_match('/BYDAY=([A-Z,\-0-9]+)/', $rrule, $m) ? $m[1] : null;

        // A test pins every arm, but the mutation run reports no verdict for the constant subject.
        // @pest-mutate-ignore: TrueToFalse
        return match (true) {
            str_contains($rrule, 'FREQ=DAILY') => $interval > 1 ? "every {$interval} days" : 'daily',
            $byday === 'MO,TU,WE,TH,FR' => 'every weekday (Monday to Friday)',
            $byday === 'MO,WE,FR' => 'every Monday, Wednesday and Friday',
            $byday === 'TU,TH' => 'every Tuesday and Thursday',
            str_contains($rrule, 'FREQ=WEEKLY') => $interval > 1 ? "every {$interval} weeks" : 'weekly',
            str_contains($rrule, 'FREQ=MONTHLY') => $interval > 1 ? "every {$interval} months" : 'monthly',
            str_contains($rrule, 'FREQ=YEARLY') => 'yearly',
            default => 'repeats',
        };
    }

    private function repeatsUntil(Event $event): ?string
    {
        if (! $event->rrule || ! preg_match('/UNTIL=(\d{8}T\d{6}Z)/', $event->rrule, $m)) {
            return null;
        }

        $local = (CarbonImmutable::createFromFormat('Ymd\THis\Z', $m[1], 'UTC') ?? throw new \LogicException('Strict parsing throws rather than returning null.'))->setTimezone($event->timezone);

        return $this->displayDate($local);
    }

    private function repeatsEnd(Event $event): ?string
    {
        if ($event->rrule && preg_match('/UNTIL=(\d{8}T\d{6}Z)/', $event->rrule, $m)) {
            return (CarbonImmutable::createFromFormat('Ymd\THis\Z', $m[1], 'UTC') ?? throw new \LogicException('Strict parsing throws rather than returning null.'))->format('Y-m-d H:i:s');
        }

        return $event->ends_at ? CarbonImmutable::parse($event->ends_at, 'UTC')->format('Y-m-d H:i:s') : null;
    }

    private function imageUrl(Image $image, int|string|null $gid): string
    {
        return url("/live/image/gid/{$gid}/{$image->filename}.{$image->extension}");
    }

    private function thumbnailHtml(Image $image, int|string|null $gid): string
    {
        $src = e($this->imageUrl($image, $gid));
        // The escape turns a missing alt into an empty string as the cast does.
        // @pest-mutate-ignore: RemoveStringCast
        $alt = e($image->is_decorative ? '' : (string) $image->alt);

        return "<picture>\n\t<img src=\"{$src}\" alt=\"{$alt}\" loading=\"lazy\"/>\n</picture>\n";
    }

    /** @return array<int, mixed>|null */
    private function titles(Event $event, string $dimension): ?array
    {
        $titles = $event->types->where('dimension', $dimension)->pluck('title')->values()->all();

        return $titles ?: null;
    }
}
