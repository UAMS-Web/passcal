<?php

declare(strict_types=1);

// cspell:ignore webcal vobject RRULE EXDATE vcal VEVENTs VEVENT DTSTART DTEND passcal

namespace App\Services\Sync\Providers;

use App\Models\LinkedCalendar;
use App\Services\Sync\CalendarSyncProvider;
use App\Services\Sync\ExternalEvent;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Sabre\VObject\Component\VCalendar;
use Sabre\VObject\Property\ICalendar\DateTime as IcsDateTime;
use Sabre\VObject\Reader;

/**
 * Generic ICS-feed provider (Google Calendar, 25Live, any webcal URL).
 * sabre/vobject expands recurrences (RRULE/EXDATE/overrides) over the window.
 *
 * @phpstan-type IcsEvent object{UID: \Stringable|null, SUMMARY: \Stringable|null, DTSTART: IcsDateTime, DTEND: IcsDateTime|null, STATUS: \Stringable|null, LOCATION: \Stringable|null, URL: \Stringable|null, DESCRIPTION: \Stringable|null, 'X-ALT-DESC': \Stringable|null}
 */
class IcsProvider implements CalendarSyncProvider
{
    public function fetch(LinkedCalendar $calendar, CarbonImmutable $from, CarbonImmutable $until): array
    {
        $url = preg_replace('/^webcal/', 'https', (string) $calendar->url)
            ?? throw new \LogicException('The scheme pattern is valid.');
        // The fake client ignores the timeout, so no test can see its value.
        // @pest-mutate-ignore: RemoveMethodCall, DecrementInteger, IncrementInteger
        $body = Http::timeout(30)->retry(2, 1000)->get($url)->throw()->body();

        /** @var VCalendar $vcal */
        $vcal = Reader::read($body, Reader::OPTION_FORGIVING);
        $vcal = $vcal->expand($from->toDateTime(), $until->toDateTime());

        // Group expanded VEVENTs back into series by UID.
        $series = [];
        /** @var list<IcsEvent> $vevents */
        $vevents = $vcal->select('VEVENT');
        foreach ($vevents as $vevent) {
            $uid = (string) $vevent->UID ?: md5($vevent->SUMMARY.$vevent->DTSTART->getValue());
            $series[$uid][] = $vevent;
        }

        $events = [];
        foreach ($series as $uid => $vevents) {
            $first = $vevents[0];
            $allDay = ! $first->DTSTART->hasTime();

            $occurrences = [];
            foreach ($vevents as $vevent) {
                $start = CarbonImmutable::instance($vevent->DTSTART->getDateTime())->utc();
                $end = $vevent->DTEND
                    ? CarbonImmutable::instance($vevent->DTEND->getDateTime())->utc()
                    : null;
                if ($allDay && $end instanceof CarbonImmutable) {
                    $end = $end->subDay(); // DTEND is exclusive for all-day events
                }

                $occurrences[] = [
                    'start' => $start,
                    'end' => $end,
                    // Any default that is not CANCELLED reads the same.
                    // @pest-mutate-ignore: EmptyStringToNotEmpty
                    'canceled' => strtoupper((string) ($vevent->STATUS ?? '')) === 'CANCELLED',
                ];
            }

            $events[] = new ExternalEvent(
                uid: $uid,
                title: trim((string) $first->SUMMARY) ?: 'Untitled event',
                descriptionHtml: $this->description($first),
                location: trim((string) ($first->LOCATION ?? '')) ?: null,
                url: trim((string) ($first->URL ?? '')) ?: null,
                allDay: $allDay,
                timezone: config()->string('passcal.timezone', 'America/Chicago'),
                occurrences: $occurrences,
            );
        }

        return $events;
    }

    /** @param IcsEvent $vevent */
    private function description(object $vevent): ?string
    {
        // Google exports HTML in X-ALT-DESC when rich; DESCRIPTION is plain text.
        $alt = $vevent->{'X-ALT-DESC'} ?? null;
        if ($alt !== null) {
            return (string) $alt;
        }

        $plain = trim((string) ($vevent->DESCRIPTION ?? ''));

        return $plain !== '' ? $plain : null;
    }
}
