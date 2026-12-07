<?php

declare(strict_types=1);

use App\Models\Event;
use App\Services\Recurrence\Expander;
use Carbon\CarbonImmutable;

/**
 * Recurrence expansion: App\Services\Recurrence\Expander.
 *
 * Accepted equivalent mutants, each annotated in the class:
 * - Dropping the `RRULE:` prefix: the library reads a bare rule the same.
 * - Dropping the no-exclusions early return: filtering keeps everything.
 *
 * @param  array<string, mixed>  $attrs
 * @return string[] occurrence starts as UTC "Y-m-d H:i", keyed as returned
 */
function expandedStarts(array $attrs): array
{
    $event = new Event(array_merge([
        'starts_at' => '2026-03-02 19:00:00', 'timezone' => 'America/Chicago', 'recurrence' => 'none',
    ], $attrs));

    return array_map(
        fn (CarbonImmutable $c): string => $c->format('Y-m-d H:i e'),
        (new Expander)->expand($event),
    );
}

it('gives a single occurrence for an event that does not recur', function (): void {
    expect(expandedStarts([]))->toBe(['2026-03-02 19:00 UTC']);
});

it('expands a rule in the local timezone across daylight saving', function (): void {
    expect(expandedStarts(['recurrence' => 'rrule', 'rrule' => 'FREQ=WEEKLY;COUNT=2']))
        ->toBe(['2026-03-02 19:00 UTC', '2026-03-09 18:00 UTC']);
});

it('leaves out excluded dates and keeps the list sequential', function (): void {
    expect(expandedStarts([
        'recurrence' => 'rrule', 'rrule' => 'FREQ=DAILY;COUNT=3', 'exdates' => ['2026-03-02 13:00:00'],
    ]))->toBe(['2026-03-03 19:00 UTC', '2026-03-04 19:00 UTC']);
});

it('reads listed dates as local time', function (): void {
    expect(expandedStarts([
        'recurrence' => 'rdate', 'rdates' => [['start' => '2026-04-01 13:00:00'], ['start' => '2026-04-08 13:00:00']],
    ]))->toBe(['2026-04-01 18:00 UTC', '2026-04-08 18:00 UTC']);
});

it('gives nothing for a date list that is missing', function (): void {
    expect(expandedStarts(['recurrence' => 'rdate']))->toBe([]);
});

it('stops a long rule at 1500 occurrences', function (): void {
    expect(expandedStarts(['recurrence' => 'rrule', 'rrule' => 'FREQ=DAILY;COUNT=1600']))->toHaveCount(1500);
});
