<?php

declare(strict_types=1);

namespace App\Services\Recurrence;

use App\Models\Event;
use Carbon\CarbonImmutable;
use RRule\RRule;

/**
 * Expands an event's recurrence into concrete occurrences.
 *
 * All recurrence math happens in the event's local timezone (wall-clock
 * semantics: a 1pm Central weekly event stays 1pm across DST), then results
 * are converted to UTC for storage/comparison.
 */
class Expander
{
    /** Hard ceiling for unbounded rules so a bad rule can't run away. */
    private const int MAX_OCCURRENCES = 1500;

    /**
     * @return CarbonImmutable[] occurrence starts, UTC
     */
    public function expand(Event $event): array
    {
        return match ($event->recurrence) {
            'rrule' => $this->applyExdates(
                $this->expandRrule(
                    $event->rrule ?? throw new \LogicException('An event that recurs by rule has one.'),
                    CarbonImmutable::parse($event->starts_at, 'UTC')->setTimezone($event->timezone),
                ),
                $event->exdates ?? [],
                $event->timezone,
            ),
            'rdate' => array_map(
                fn (array $d): CarbonImmutable => CarbonImmutable::parse($d['start'], $event->timezone)->utc(),
                $event->rdates ?? [],
            ),
            default => [CarbonImmutable::parse($event->starts_at, 'UTC')],
        };
    }

    /**
     * @param  CarbonImmutable  $localStart  DTSTART in the event's local timezone
     * @return CarbonImmutable[] occurrence starts, UTC
     */
    public function expandRrule(string $rrule, CarbonImmutable $localStart): array
    {
        // The library reads a bare rule the same way as a prefixed one.
        // @pest-mutate-ignore: ConcatRemoveLeft
        $rule = new RRule('RRULE:'.$rrule, $localStart->toDateTime());

        $out = [];
        // php-rrule yields occurrences already in DTSTART's timezone with
        // wall-clock semantics (13:00 local stays 13:00 across DST).
        /** @var \DateTimeInterface $occurrence */
        foreach ($rule as $occurrence) {
            $out[] = CarbonImmutable::instance($occurrence)->utc();
            if (count($out) >= self::MAX_OCCURRENCES) {
                break;
            }
        }

        return $out;
    }

    /**
     * @param  CarbonImmutable[]  $occurrences  UTC
     * @param  string[]  $exdates  local wall-clock "Y-m-d H:i:s"
     * @return CarbonImmutable[]
     */
    private function applyExdates(array $occurrences, array $exdates, string $timezone): array
    {
        if ($exdates === []) {
            // A shortcut only: filtering against no exclusions keeps every occurrence.
            // @pest-mutate-ignore: RemoveEarlyReturn
            return $occurrences;
        }

        $excluded = array_flip(array_map(
            fn (string $d): string => CarbonImmutable::parse($d, $timezone)->utc()->format('Y-m-d H:i'),
            $exdates,
        ));

        return array_values(array_filter(
            $occurrences,
            fn (CarbonImmutable $c): bool => ! isset($excluded[$c->format('Y-m-d H:i')]),
        ));
    }
}
