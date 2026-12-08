<?php

declare(strict_types=1);

namespace App\Services\Recurrence;

use Carbon\CarbonImmutable;

/**
 * Maps LiveWhale's repeats* fields onto an RFC 5545 RRULE string.
 *
 * LiveWhale `repeats` codes (verified empirically against the UAMS dump):
 *   1 = daily            (repeats_every = interval)
 *   2 = weekly           (repeats_on = comma list of weekdays, 1=Sun … 7=Sat, local time)
 *   3 = monthly          (repeats_by: 1 = by month-day, 2 = by weekday position)
 *   4 = every weekday    (Mon–Fri)
 *   5 = Mon/Wed/Fri
 *   6 = Tue/Thu
 *   7 = yearly           (repeats_every = interval)
 *
 * Bounds: repeats_until (datetime, stored UTC like all dump datetimes) or
 * repeats_occurrences (COUNT). DTSTART is handled by the expander, not here.
 */
class LiveWhaleRecurrenceMapper
{
    private const array WEEKDAYS = [1 => 'SU', 2 => 'MO', 3 => 'TU', 4 => 'WE', 5 => 'TH', 6 => 'FR', 7 => 'SA'];

    /**
     * @param  object{repeats: int|string|null, repeats_on: ?string, repeats_by: int|string|null, repeats_every: int|string|null, repeats_until: ?string, repeats_occurrences: int|string|null}  $row  a LiveWhale event occurrence row
     *                                                                                                                                                                                                 (rule fields are replicated on every row of a series)
     * @param  CarbonImmutable  $localStart  series start in the event's local timezone
     */
    public function toRrule(object $row, CarbonImmutable $localStart): ?string
    {
        $parts = match ((int) $row->repeats) {
            1 => ['FREQ=DAILY'],
            2 => ['FREQ=WEEKLY', 'BYDAY='.$this->byDayList($row->repeats_on)],
            3 => ['FREQ=MONTHLY', (int) $row->repeats_by === 2
                ? 'BYDAY='.$this->nthWeekday($localStart)
                : 'BYMONTHDAY='.$localStart->day],
            4 => ['FREQ=WEEKLY', 'BYDAY=MO,TU,WE,TH,FR'],
            5 => ['FREQ=WEEKLY', 'BYDAY=MO,WE,FR'],
            6 => ['FREQ=WEEKLY', 'BYDAY=TU,TH'],
            7 => ['FREQ=YEARLY'],
            default => null,
        };

        if ($parts === null) {
            return null;
        }

        // Any fallback of 1 or less means no interval.
        // @pest-mutate-ignore: DecrementInteger, IncrementInteger
        $interval = (int) ($row->repeats_every ?? 0);
        if ($interval > 1) {
            $parts[] = 'INTERVAL='.$interval;
        }

        if (! empty($row->repeats_until)) {
            // RFC 5545: with a tz-aware DTSTART, UNTIL must be UTC. LiveWhale's
            // repeats_until is already UTC in the dump.
            $parts[] = 'UNTIL='.CarbonImmutable::parse($row->repeats_until, 'UTC')->format('Ymd\THis\Z');
        } elseif (! empty($row->repeats_occurrences)) {
            $parts[] = 'COUNT='.(int) $row->repeats_occurrences;
        }

        return implode(';', $parts);
    }

    /** "2,4,5" (1=Sun…7=Sat) → "MO,WE,TH" */
    private function byDayList(?string $repeatsOn): string
    {
        $days = array_filter(array_map(trim(...), explode(',', (string) $repeatsOn)));

        return implode(',', array_map(fn (string $d): string => self::WEEKDAYS[(int) $d], $days));
    }

    /** Monthly-by-weekday-position, e.g. third Monday → "3MO"; 5th occurrence = "last" → "-1MO". */
    private function nthWeekday(CarbonImmutable $localStart): string
    {
        $nth = intdiv($localStart->day - 1, 7) + 1;
        $day = self::WEEKDAYS[$localStart->dayOfWeek + 1];

        return ($nth === 5 ? -1 : $nth).$day;
    }
}
