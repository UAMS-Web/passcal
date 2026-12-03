<?php

declare(strict_types=1);

use App\Services\Recurrence\Expander;
use App\Services\Recurrence\LiveWhaleRecurrenceMapper;
use Carbon\CarbonImmutable;

/**
 * Mapping of LiveWhale recurrence rows to RRULE strings
 * (App\Services\Recurrence\LiveWhaleRecurrenceMapper) and the expansion of an
 * RRULE across a daylight-saving change (App\Services\Recurrence\Expander).
 */
function recurrenceRow(array $attrs): object
{
    return (object) array_merge([
        'repeats' => null, 'repeats_on' => null, 'repeats_by' => null,
        'repeats_every' => null, 'repeats_until' => null, 'repeats_occurrences' => null,
    ], $attrs);
}

function centralTime(string $dt): CarbonImmutable
{
    return CarbonImmutable::parse($dt, 'America/Chicago');
}

it('maps a weekly rule with a weekday list', function (): void {
    $rrule = (new LiveWhaleRecurrenceMapper)->toRrule(
        recurrenceRow(['repeats' => 2, 'repeats_on' => '3,5', 'repeats_until' => '2026-02-01 05:59:59']),
        centralTime('2026-01-06 13:00'),
    );

    expect($rrule)->toBe('FREQ=WEEKLY;BYDAY=TU,TH;UNTIL=20260201T055959Z');
});

it('maps the preset repeat codes', function (int $code, string $expected): void {
    $rrule = (new LiveWhaleRecurrenceMapper)->toRrule(
        recurrenceRow(['repeats' => $code]),
        centralTime('2026-01-05 09:00'),
    );

    expect($rrule)->toContain($expected);
})->with([
    'weekdays' => [4, 'BYDAY=MO,TU,WE,TH,FR'],
    'monday wednesday friday' => [5, 'BYDAY=MO,WE,FR'],
    'tuesday thursday' => [6, 'BYDAY=TU,TH'],
    'yearly' => [7, 'FREQ=YEARLY'],
]);

it('maps a monthly rule by weekday position', function (): void {
    // Jan 19 2026 is the third Monday.
    $rrule = (new LiveWhaleRecurrenceMapper)->toRrule(
        recurrenceRow(['repeats' => 3, 'repeats_by' => 2, 'repeats_occurrences' => 3]),
        centralTime('2026-01-19 12:00'),
    );

    expect($rrule)->toBe('FREQ=MONTHLY;BYDAY=3MO;COUNT=3');
});

it('preserves the wall clock when expansion crosses a daylight-saving change', function (): void {
    // Weekly Thursday 13:00 Central, crossing spring-forward (2026-03-08).
    $starts = (new Expander)->expandRrule(
        'FREQ=WEEKLY;BYDAY=TH;COUNT=3',
        centralTime('2026-03-05 13:00'),
    );

    // UTC offsets shift -06:00 to -05:00 but the local wall clock holds at 13:00.
    expect($starts[0]->format('Y-m-d H:i'))->toBe('2026-03-05 19:00')
        ->and($starts[1]->format('Y-m-d H:i'))->toBe('2026-03-12 18:00')
        ->and($starts[2]->format('Y-m-d H:i'))->toBe('2026-03-19 18:00');
});
